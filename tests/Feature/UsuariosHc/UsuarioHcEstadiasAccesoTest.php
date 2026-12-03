<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Notifications\FallecidaConEstadiaActiva;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** DOC-26 con DOC-27 (UHC-19, UHC-21): acceso por estadías y aviso de «Fallecida». */
class UsuarioHcEstadiasAccesoTest extends TestCase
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
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create();
    }

    private function componente(string $nombre, string $slug): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'slug' => $slug, 'modulos' => ['usuarios_hc']]);
    }

    private function estadia(Componente $componente, string $estado = 'activa'): void
    {
        Estadia::factory()->en($componente)->{$estado}()->create(['usuario_hc_id' => $this->ficha->id]);
    }

    private function puede(RolDependencia $rol, Componente $parado, string $habilidad, ?Componente $suyo = null): bool
    {
        $usuario = $this->usuarioCon($rol, $this->dependencia, $suyo ?? $parado);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($parado);

        return Gate::forUser($usuario)->allows($habilidad, $this->ficha->fresh());
    }

    public function test_ca24_solo_el_componente_de_la_estadia_activa_edita(): void
    {
        $this->estadia($this->estabilizacion);

        $this->assertTrue($this->puede(RolDependencia::Edicion, $this->estabilizacion, 'update'));
        $this->assertFalse($this->puede(RolDependencia::Coordinacion, $this->basica, 'update'), 'el de registro ya no edita');
    }

    public function test_ca24_sin_estadias_validas_edita_el_de_registro(): void
    {
        $this->estadia($this->estabilizacion, 'anulada');

        $this->assertTrue($this->puede(RolDependencia::Edicion, $this->basica, 'update'));
        $this->assertFalse($this->puede(RolDependencia::Edicion, $this->estabilizacion, 'update'));
    }

    public function test_ca24_sin_activa_solo_el_lider_y_el_superadministrador_editan(): void
    {
        $this->estadia($this->estabilizacion, 'egresada');

        $this->assertFalse($this->puede(RolDependencia::Coordinacion, $this->estabilizacion, 'update'));
        $this->assertFalse($this->puede(RolDependencia::Coordinacion, $this->basica, 'update'));
        $this->assertTrue($this->puede(RolDependencia::Administracion, $this->basica, 'update', $this->basica));

        $super = User::factory()->superadmin()->create();
        app(ContextoDependencia::class)->establecer($this->dependencia);
        $this->assertTrue(Gate::forUser($super)->allows('update', $this->ficha->fresh()));
    }

    public function test_ca25_estadia_activa_o_egresada_da_acceso_y_la_anulada_no(): void
    {
        $otro = $this->componente('Otro', 'otro');
        $this->estadia($this->estabilizacion, 'egresada');
        $this->estadia($otro, 'anulada');
        $this->assertTrue($this->puede(RolDependencia::Edicion, $this->estabilizacion, 'verCaracterizacion'));
        $this->assertFalse($this->puede(RolDependencia::Edicion, $otro, 'verCaracterizacion'));
    }

    public function test_ca26_fallecida_con_estadia_activa_avisa_a_la_coordinacion_y_al_lider_sin_egresar(): void
    {
        $this->estadia($this->estabilizacion);
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);
        $otraCoordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        Notification::fake();

        $this->actingAs($coordinacion);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($this->estabilizacion);
        $f = $this->ficha->fresh();
        app(FichasUsuariosHc::class)->corregir($f, ['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-11-01', 'causa_fallecimiento' => 'No se conoce'], $f->revision, 'Informe de la sede');

        Notification::assertSentTo([$coordinacion, $lider], FallecidaConEstadiaActiva::class);
        Notification::assertNotSentTo($otraCoordinacion, FallecidaConEstadiaActiva::class);
        $this->assertSame(Estadia::ACTIVA, Estadia::entreComponentes()->where('usuario_hc_id', $f->id)->value('estado'));
    }

    public function test_ca26_sin_estadia_activa_no_avisa(): void
    {
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        Notification::fake();

        $this->actingAs($coordinacion);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($this->basica);
        $f = $this->ficha->fresh();
        app(FichasUsuariosHc::class)->corregir($f, ['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-11-01', 'causa_fallecimiento' => 'No se conoce'], $f->revision, 'Informe');

        Notification::assertNothingSent();
    }
}
