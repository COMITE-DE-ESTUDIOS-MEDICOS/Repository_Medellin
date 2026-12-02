<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use App\Notifications\FallecidaConEstadiaActiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** DOC-26 (UHC-11): la ficha y su historial. */
class UsuariosHcFichaTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $estabilizacion;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = $this->componente('Básica', 'basica');
        $this->estabilizacion = $this->componente('Estabilización', 'estabilizacion');
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez', 'alias' => null]);
    }

    private function componente(string $nombre, string $slug): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'slug' => $slug, 'modulos' => ['usuarios_hc']]);
    }

    private function como(RolDependencia $rol, Componente $componente)
    {
        return $this->actingAs($this->usuarioCon($rol, $this->dependencia, $componente));
    }

    public function test_doc26_ca12_pantalla_la_edad_y_los_datos_vacios_se_dicen_con_su_texto(): void
    {
        $this->como(RolDependencia::Edicion, $this->basica)->get(route('usuarios-hc.show', $this->ficha))
            ->assertOk()->assertSee('Ana Gómez')->assertSee('Básica')
            ->assertSee('No informado')->assertSee('Sin información')->assertSee('Viva');

        CaracterizacionUsuarioHc::create(['usuario_hc_id' => $this->ficha->id, 'fecha_nacimiento' => now()->subYears(30)->subDay()]);

        $this->como(RolDependencia::Edicion, $this->basica)->get(route('usuarios-hc.show', $this->ficha))
            ->assertOk()->assertSee('30')->assertDontSee('Sin información');
    }

    public function test_doc26_ca14_se_ve_la_ficha_con_el_boton_de_corregir_solo_a_quien_puede(): void
    {
        $this->como(RolDependencia::Edicion, $this->basica)->get(route('usuarios-hc.show', $this->ficha))
            ->assertSee(route('usuarios-hc.edit', $this->ficha), false)
            ->assertSee(route('usuarios-hc.caracterizacion', $this->ficha), false)
            ->assertSee(route('usuarios-hc.historial', $this->ficha), false);

        $this->como(RolDependencia::Lectura, $this->basica)->get(route('usuarios-hc.show', $this->ficha))
            ->assertOk()->assertDontSee(route('usuarios-hc.edit', $this->ficha), false);
    }

    public function test_doc26_ca16_otro_componente_y_lectura_no_ven_caracterizacion_ni_historial(): void
    {
        foreach ([[RolDependencia::Edicion, $this->estabilizacion], [RolDependencia::Lectura, $this->basica]] as [$rol, $componente]) {
            $this->como($rol, $componente)->get(route('usuarios-hc.show', $this->ficha))
                ->assertOk()->assertSee('Ana Gómez')
                ->assertDontSee(route('usuarios-hc.caracterizacion', $this->ficha), false)
                ->assertDontSee(route('usuarios-hc.historial', $this->ficha), false)
                ->assertDontSee('Sin información');
            $this->get(route('usuarios-hc.caracterizacion', $this->ficha))->assertForbidden();
            $this->get(route('usuarios-hc.historial', $this->ficha))->assertForbidden();
        }
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioHcConsultado->value)->count());

        $this->como(RolDependencia::Administracion, $this->estabilizacion)->get(route('usuarios-hc.historial', $this->ficha))->assertOk();
    }

    public function test_doc26_ca17_abrir_el_historial_queda_auditado_cada_vez_y_sin_valores(): void
    {
        CambioUsuarioHc::create(['usuario_hc_id' => $this->ficha->id, 'user_id' => null, 'componente_id' => $this->basica->id,
            'seccion' => 'identificacion', 'campo' => 'alias', 'antes' => null, 'despues' => 'Pepe', 'motivo' => 'Lo dijo él']);

        $this->como(RolDependencia::Edicion, $this->basica)->get(route('usuarios-hc.historial', $this->ficha))
            ->assertOk()->assertSee('Alias')->assertSee('No informado')->assertSee('Pepe')->assertSee('Lo dijo él');
        $this->get(route('usuarios-hc.historial', $this->ficha))->assertOk();

        $auditoria = Auditoria::where('accion', AccionAuditoria::UsuarioHcConsultado->value)->get();
        $this->assertCount(2, $auditoria);
        $this->assertSame(['parte' => 'historial'], $auditoria->first()->datos);
        $this->assertStringNotContainsString('Pepe', json_encode($auditoria->toArray()));
    }

    public function test_dos_campos_guardados_juntos_salen_en_un_solo_desplegable(): void
    {
        $momento = now()->subHour();
        foreach (['alias' => 'Pepe', 'segundo_nombre' => 'Luz'] as $campo => $valor) {
            $c = CambioUsuarioHc::create(['usuario_hc_id' => $this->ficha->id, 'user_id' => null, 'componente_id' => $this->basica->id,
                'seccion' => 'identificacion', 'campo' => $campo, 'antes' => null, 'despues' => $valor, 'motivo' => 'Corrección']);
            $c->forceFill(['created_at' => $momento])->save();
        }

        $html = $this->como(RolDependencia::Edicion, $this->basica)->get(route('usuarios-hc.historial', $this->ficha))
            ->assertOk()->assertSee('2 cambios')->assertSee('Identificación')->assertSee('Pepe')->assertSee('Luz')->getContent();
        $this->assertSame(1, substr_count($html, '<details class="group'));
    }

    public function test_doc26_ca31_ficha_de_otra_dependencia_da_no_encontrado_en_la_ficha_y_el_historial(): void
    {
        $otra = Dependencia::factory()->create();
        $ajena = UsuarioHc::factory()->en(Componente::factory()->create(['dependencia_id' => $otra->id, 'modulos' => ['usuarios_hc']]))->create();
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia, $this->basica);
        $this->darRol($lider, RolDependencia::Administracion, $otra);

        $this->actingAs($lider)->withSession(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id]);
        $this->get(route('usuarios-hc.show', $ajena))->assertNotFound();
        $this->get(route('usuarios-hc.historial', $ajena))->assertNotFound();

        foreach (['show' => 'can:view,usuarioHc', 'historial' => 'can:verCaracterizacion,usuarioHc'] as $nombre => $permiso) {
            $this->assertContains($permiso, Route::getRoutes()->getByName("usuarios-hc.{$nombre}")->gatherMiddleware());
        }
        $this->get('/usuarios-hc/abc')->assertNotFound();
    }

    public function test_doc26_la_notificacion_de_fallecida_apunta_a_la_ficha(): void
    {
        $estadia = Estadia::factory()->en($this->basica)->activa()->create(['usuario_hc_id' => $this->ficha->id]);
        $datos = (new FallecidaConEstadiaActiva($this->ficha, $estadia))->toArray(new \stdClass);

        $this->assertSame(route('usuarios-hc.show', $this->ficha, false), $datos['url']);
    }

    public function test_doc26_la_ficha_sin_foto_muestra_iniciales_y_sin_estadia_lo_dice(): void
    {
        $this->como(RolDependencia::Lectura, $this->basica)->get(route('usuarios-hc.show', $this->ficha))
            ->assertOk()->assertSee('AG')->assertSee('Sin alias')->assertSee('Sin estadía activa')->assertDontSee('Activa en');
    }

    /** DOC-27 (plan D1): otro componente, incluso Lectura, sabe dónde está activa la persona, y nada más de la estadía. */
    public function test_doc26_la_ficha_dice_en_que_componente_esta_activa_sin_datos_de_la_estadia(): void
    {
        $estadia = Estadia::factory()->en($this->basica)->activa()->create(['usuario_hc_id' => $this->ficha->id, 'sede_nombre' => 'Sede Secreta']);

        $this->como(RolDependencia::Lectura, $this->estabilizacion)->get(route('usuarios-hc.show', $this->ficha))
            ->assertOk()->assertSee('Activa en Básica')->assertDontSee('Sede Secreta')
            ->assertDontSee($estadia->ingreso_en->fechaHora());
    }
}
