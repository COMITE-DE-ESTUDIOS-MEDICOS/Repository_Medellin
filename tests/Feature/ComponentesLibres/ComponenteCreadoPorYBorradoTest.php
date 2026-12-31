<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\Turnos\Componentes;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Scopes\ComponenteScope;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-37, CLI-02: base de CA-30 y CA-32 (creado_por y borrado lógico). */
class ComponenteCreadoPorYBorradoTest extends TestCase
{
    use RefreshDatabase;

    private function migracion(): Migration
    {
        return require database_path('migrations/2026_12_16_000001_componentes_creado_por_y_borrado.php');
    }

    public function test_doc37_ca32_la_migracion_sube_y_baja(): void
    {
        $this->assertTrue(Schema::hasColumns('componentes', ['creado_por', 'deleted_at']));

        $this->migracion()->down();
        $this->assertFalse(Schema::hasColumn('componentes', 'creado_por'));
        $this->assertFalse(Schema::hasColumn('componentes', 'deleted_at'));

        $this->migracion()->up();
        $this->assertTrue(Schema::hasColumns('componentes', ['creado_por', 'deleted_at']));
    }

    public function test_doc37_ca32_se_guarda_creado_por_al_crear_y_no_cambia_al_editar(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $super = User::factory()->superadmin()->create();
        $this->actingAs($super);
        app(ContextoDependencia::class)->establecer($dependencia);
        app(ContextoDependencia::class)->establecerComponente($calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Estabilización', 'modulos' => ['turnos'], 'nodos' => []])
            ->assertHasNoFormErrors();

        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'estabilizacion')->sole();
        $this->assertSame($super->id, $nuevo->creado_por);
        $this->assertTrue($nuevo->creadoPor->is($super));
        $this->assertNull($calle->fresh()->creado_por);

        // Otro superadministrador edita: el creador sigue siendo el primero.
        $otro = User::factory()->superadmin()->create();
        $this->actingAs($otro);
        app(ContextoDependencia::class)->establecerComponente($nuevo);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(EditAction::class)->table($nuevo), ['nombre' => 'Estabilización 2', 'nodos' => []])
            ->assertHasNoFormErrors();

        $this->assertSame($super->id, $nuevo->fresh()->creado_por);
    }

    public function test_doc37_ca30_eliminar_es_borrado_logico_y_las_acciones_nuevas_tienen_etiqueta(): void
    {
        $componente = Componente::factory()->create(['activo' => false]);

        $componente->delete();

        $this->assertSoftDeleted('componentes', ['id' => $componente->id]);
        // Sin ComponenteScope (como el selector y el middleware), el eliminado no aparece.
        $this->assertNull(Componente::withoutGlobalScope(ComponenteScope::class)->find($componente->id));
        $this->assertNotNull(Componente::withoutGlobalScope(ComponenteScope::class)->withTrashed()->find($componente->id));
        $this->assertNotSame('', AccionAuditoria::ComponenteEstado->etiqueta());
        $this->assertNotSame('', AccionAuditoria::ComponenteEliminado->etiqueta());
    }

    public function test_doc37_ca30_un_componente_eliminado_no_se_acepta_al_registrar_una_persona(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $otro = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Otro', 'slug' => 'otro']);
        $yo = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia, $calle);
        $ficha = fn (Componente $c) => ['documento' => '99887766', 'nombre' => 'Persona', 'cargo' => 'Monitor', 'componente_id' => $c->id];

        // Vigente: la regla de componente_id pasa (lo que venga después no es de esta prueba).
        $this->actingAs($yo)->post(route('admin.turnos.colaboradores.store'), $ficha($otro))
            ->assertSessionDoesntHaveErrors('componente_id');

        $otro->delete();

        $this->actingAs($yo)->post(route('admin.turnos.colaboradores.store'), $ficha($otro))
            ->assertSessionHasErrors('componente_id');
    }
}
