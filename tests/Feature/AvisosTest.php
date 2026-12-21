<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Models\Aviso;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Notifications\AvisoDelSistema;
use App\Services\Avisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Avisos por la campana: los de Administración y los de cada versión. */
class AvisosTest extends TestCase
{
    use RefreshDatabase;

    private const CHANGELOG = <<<'MD'
        # Cambios

        ## v2.4

        - Turnos con QR.
        - Reporte para Excel.

        ## v2.3

        - Algo anterior.
        MD;

    public function test_administracion_envia_un_aviso_a_ciertos_roles(): void
    {
        Notification::fake();

        $dependencia = Dependencia::factory()->create();
        $admin = $this->usuarioCon(RolDependencia::Administracion, $dependencia);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia);
        $lector = $this->usuarioCon(RolDependencia::Lectura, $dependencia);

        $this->actingAs($admin)
            ->post(route('admin.avisos.store'), [
                'titulo' => 'Mantenimiento', 'mensaje' => 'El sábado no habrá servicio.', 'roles' => ['edicion'], 'componentes' => $this->componentesDe($dependencia),
            ])
            ->assertSessionHas('exito', 'Aviso enviado a 1 persona.');

        Notification::assertSentTo($editor, AvisoDelSistema::class);
        Notification::assertNotSentTo($lector, AvisoDelSistema::class);
        $this->assertSame($admin->id, Aviso::sole()->enviado_por);
    }

    public function test_sin_roles_va_para_todos_los_de_la_dependencia_y_no_para_otra(): void
    {
        Notification::fake();

        $dependencia = Dependencia::factory()->create();
        $admin = $this->usuarioCon(RolDependencia::Administracion, $dependencia);
        $lector = $this->usuarioCon(RolDependencia::Lectura, $dependencia);
        $ajeno = $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());

        $this->actingAs($admin)->post(route('admin.avisos.store'), ['titulo' => 'Hola', 'mensaje' => 'Para todos', 'componentes' => $this->componentesDe($dependencia)]);

        // DOC-25 (P-04, Edwar 2026-11-24): Administración, sin componente, lo recibe como antes.
        Notification::assertSentTo([$admin, $lector], AvisoDelSistema::class);
        Notification::assertNotSentTo($ajeno, AvisoDelSistema::class);
    }

    /** DOC-25: el formulario exige al menos un componente; aquí, todos los de la dependencia. */
    private function componentesDe(Dependencia $dependencia): array
    {
        return Componente::withoutGlobalScopes()->where('dependencia_id', $dependencia->id)->pluck('id')->all();
    }

    public function test_coordinacion_no_envia_avisos(): void
    {
        $dependencia = Dependencia::factory()->create();
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia);

        $this->actingAs($coordinador)->get(route('admin.avisos.index'))->assertForbidden();
        $this->actingAs($coordinador)->post(route('admin.avisos.store'), ['titulo' => 'x', 'mensaje' => 'y'])->assertForbidden();
    }

    public function test_la_seccion_de_la_version_se_lee_del_changelog(): void
    {
        $avisos = app(Avisos::class);

        $this->assertSame('Turnos con QR. · Reporte para Excel.', $avisos->seccionDe('v2.4', self::CHANGELOG));
        $this->assertNull($avisos->seccionDe('v2.9', self::CHANGELOG));
        $this->assertNull($avisos->seccionDe('v2.', self::CHANGELOG), 'No confunde v2. con v2.4.');
    }

    public function test_cada_version_se_anuncia_una_sola_vez_y_las_beta_no(): void
    {
        Notification::fake();
        $usuario = $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());
        $avisos = app(Avisos::class);

        $this->assertNull($avisos->anunciarVersion('v2.4-beta.3', self::CHANGELOG));
        $this->assertNull($avisos->anunciarVersion('v2.x-dev', self::CHANGELOG));

        $aviso = $avisos->anunciarVersion('v2.4', self::CHANGELOG);
        $this->assertSame('Documenta se actualizó a v2.4', $aviso->titulo);
        Notification::assertSentTo($usuario, AvisoDelSistema::class);

        $this->assertNull($avisos->anunciarVersion('v2.4', self::CHANGELOG), 'Desplegar dos veces no avisa dos veces.');
    }

    public function test_el_menu_muestra_la_version(): void
    {
        config(['app.version' => 'v2.7']);
        $usuario = $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());

        $this->actingAs($usuario)->get(route('documentos.index'))->assertSee('v2.7');
    }

    public function test_doc38_ca10_el_aviso_sale_sin_marcas_y_con_las_palabras_completas(): void
    {
        $changelog = "## v2.7\n\n- **Auditoría:** la página `ya` no falla.\n- Con **negrita** en medio.\n- “Comillas” al inicio.\n* Otra con asterisco.\n";

        $texto = app(Avisos::class)->seccionDe('v2.7', $changelog);

        $this->assertSame('Auditoría: la página ya no falla. · Con negrita en medio. · “Comillas” al inicio. · Otra con asterisco.', $texto);
        $this->assertStringNotContainsString('**', $texto);
        $this->assertStringNotContainsString('`', $texto);
    }

    public function test_doc38_ca11_los_avisos_de_administracion_salen_como_se_escribieron(): void
    {
        Notification::fake();
        $dependencia = Dependencia::factory()->create();
        $admin = $this->usuarioCon(RolDependencia::Administracion, $dependencia);
        $antes = Aviso::create(['titulo' => 'Viejo', 'mensaje' => '**Auditoría:** como se guardó', 'version' => 'v2.3']);

        $this->actingAs($admin)->post(route('admin.avisos.store'), [
            'titulo' => 'Mantenimiento', 'mensaje' => '**Ojo:** el `sábado` no hay servicio.', 'componentes' => $this->componentesDe($dependencia),
        ]);

        $this->assertSame('**Ojo:** el `sábado` no hay servicio.', Aviso::where('titulo', 'Mantenimiento')->value('mensaje'));
        $this->assertSame('**Auditoría:** como se guardó', $antes->fresh()->mensaje);
    }
}
