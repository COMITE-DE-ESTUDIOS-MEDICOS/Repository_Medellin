<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\ContextoDependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DOC-37, CLI-03: quién puede qué sobre los componentes (la política manda, no la vista). */
class AdministrarComponentesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $otro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->otro = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    /** @return array<string, array{User, bool, bool, bool}> usuario, crea, administra, edita reglas del propio */
    private function roles(): array
    {
        $con = fn (RolDependencia $r) => $this->usuarioCon($r, $this->dependencia, $this->calle);

        return [
            'superadministrador' => [User::factory()->superadmin()->create(), true, true, true],
            'Administración' => [$con(RolDependencia::Administracion), true, false, true],
            'Coordinación' => [$con(RolDependencia::Coordinacion), true, false, true],
            'Edición' => [$con(RolDependencia::Edicion), false, false, false],
            'Lectura' => [$con(RolDependencia::Lectura), false, false, false],
        ];
    }

    private function parado(User $usuario, Componente $componente): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($componente);
    }

    public function test_doc37_ca01_superadministrador_y_coordinacion_crean_un_componente_solo_con_el_nombre(): void
    {
        foreach ($this->roles() as $rol => [$usuario, $crea]) {
            $this->parado($usuario, $this->calle);
            $this->assertSame($crea, $usuario->can('create', Componente::class), $rol);
        }
    }

    public function test_doc37_ca21_coordinacion_crea_con_modulos_y_edicion_y_lectura_no(): void
    {
        $roles = $this->roles();
        $this->parado($roles['Coordinación'][0], $this->calle);
        $this->assertTrue($roles['Coordinación'][0]->can('create', Componente::class));

        foreach (['Edición', 'Lectura'] as $rol) {
            $this->parado($roles[$rol][0], $this->calle);
            $this->assertFalse($roles[$rol][0]->can('create', Componente::class), $rol);
        }
    }

    public function test_doc37_ca21_crear_no_cuenta_en_otra_dependencia(): void
    {
        $roles = $this->roles();
        $ajena = Dependencia::factory()->create();
        $this->actingAs($roles['Coordinación'][0]);
        app(ContextoDependencia::class)->establecer($ajena);

        $this->assertFalse($roles['Coordinación'][0]->can('create', Componente::class));
    }

    public function test_doc37_ca28_solo_el_superadministrador_administra_y_elimina_solo_inactivos(): void
    {
        $inactivo = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'slug' => 'viejo', 'nombre' => 'Viejo', 'activo' => false]);

        foreach ($this->roles() as $rol => [$usuario, , $administra]) {
            foreach ([$this->calle, $this->otro] as $componente) {
                $this->parado($usuario, $this->calle);
                $this->assertSame($administra, $usuario->can('administrar', $componente), "$rol administrar");
                $this->assertFalse($usuario->can('delete', $componente), "$rol delete activo");
            }
            $this->assertSame($administra, $usuario->can('delete', $inactivo), "$rol delete inactivo");
        }
    }

    public function test_doc37_ca28_administrar_y_eliminar_no_cruzan_de_dependencia(): void
    {
        $ajeno = Componente::factory()->create(['dependencia_id' => Dependencia::factory()->create()->id, 'slug' => 'x', 'nombre' => 'X', 'activo' => false]);
        $super = User::factory()->superadmin()->create();
        $this->parado($super, $this->calle);

        $this->assertFalse($super->can('administrar', $ajeno));
        $this->assertFalse($super->can('delete', $ajeno));
    }

    public function test_doc37_ca31_reglas_y_nodos_solo_en_el_componente_donde_se_esta_parado(): void
    {
        foreach ($this->roles() as $rol => [$usuario, , , $edita]) {
            $this->parado($usuario, $this->calle);
            $this->assertSame($edita, $usuario->can('update', $this->calle), "$rol propio");
            $this->assertFalse($usuario->can('update', $this->otro), "$rol otro componente");
        }
    }

    public function test_doc37_ca31_update_no_vale_en_otra_dependencia(): void
    {
        $roles = $this->roles();
        $ajeno = Componente::factory()->create(['dependencia_id' => Dependencia::factory()->create()->id, 'slug' => 'y', 'nombre' => 'Y']);
        $this->parado($roles['Coordinación'][0], $ajeno);

        $this->assertFalse($roles['Coordinación'][0]->can('update', $ajeno));
    }
}
