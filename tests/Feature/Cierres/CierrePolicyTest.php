<?php

namespace Tests\Feature\Cierres;

use App\Enums\RolDependencia;
use App\Models\Cierre;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Sede;
use App\Models\User;
use App\Services\ContextoDependencia;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-30 (CIE-01, plan D1 y D6): el modelo Cierre y CierrePolicy. */
class CierrePolicyTest extends TestCase
{
    use RefreshDatabase;

    /** Lectura, Edición, Coordinación, Administración. */
    private const POR_ROL = [
        'viewAny' => [true, true, true, true],
        'view' => [true, true, true, true],
        'descargar' => [true, true, true, true],
        'create' => [false, false, true, true],
        'reabrir' => [false, false, true, true],
    ];

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $estabilizacion;

    private Sede $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        $this->dependencia = Dependencia::factory()->create();
        $this->basica = $this->componente($this->dependencia, 'Básica', 'basica');
        $this->estabilizacion = $this->componente($this->dependencia, 'Estabilización', 'estabilizacion');
        $this->sede = Sede::factory()->en($this->basica)->create(['nombre' => 'San Cristóbal']);
    }

    private function componente(Dependencia $dependencia, string $nombre, string $slug, array $modulos = ['ingresos_egresos']): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => $nombre, 'slug' => $slug, 'modulos' => $modulos]);
    }

    /** Fija dependencia y componente a mano, como el middleware. */
    private function parado(User $usuario, Componente $componente): User
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer(Dependencia::find($componente->dependencia_id));
        $contexto->establecerComponente($componente);

        return $usuario;
    }

    private function puede(User $usuario, string $habilidad, Cierre|string $argumento): bool
    {
        return Gate::forUser($usuario)->allows($habilidad, $argumento);
    }

    private function argumento(string $habilidad, Cierre $cierre): Cierre|string
    {
        return in_array($habilidad, ['viewAny', 'create'], true) ? Cierre::class : $cierre;
    }

    public function test_doc30_ca20_solo_coordinacion_lider_y_superadministrador_cierran_y_reabren(): void
    {
        $vigente = Cierre::factory()->en($this->sede)->create();
        $reabierto = Cierre::factory()->en($this->sede)->reabierto()->create(['version' => 2]);

        $roles = [RolDependencia::Lectura, RolDependencia::Edicion, RolDependencia::Coordinacion, RolDependencia::Administracion];
        foreach ($roles as $i => $rol) {
            $usuario = $this->parado($this->usuarioCon($rol, $this->dependencia, $this->basica), $this->basica);
            foreach (self::POR_ROL as $habilidad => $permitidos) {
                $this->assertSame($permitidos[$i], $this->puede($usuario, $habilidad, $this->argumento($habilidad, $vigente)), "{$rol->value} $habilidad");
            }
            $this->assertFalse($this->puede($usuario, 'reabrir', $reabierto), "{$rol->value}: un cierre ya reabierto no se reabre otra vez.");
        }

        // Coordinador líder (Administración sin componente) y superadministrador, parados en Básica.
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $super = User::factory()->superadmin()->create();
        foreach ([$lider, $super] as $usuario) {
            $this->parado($usuario, $this->basica);
            foreach (array_keys(self::POR_ROL) as $habilidad) {
                $this->assertTrue($this->puede($usuario, $habilidad, $this->argumento($habilidad, $vigente)), $habilidad);
            }
            $this->assertFalse($this->puede($usuario, 'reabrir', $reabierto));
        }
    }

    public function test_doc30_ca20_otro_componente_y_otra_dependencia_lo_niegan_todo_aunque_el_rol_alcance(): void
    {
        $cierre = Cierre::factory()->en($this->sede)->create();
        $otra = Dependencia::factory()->create();
        $ajeno = Cierre::factory()->en(Sede::factory()->en($this->componente($otra, 'Básica', 'basica'))->create())->create();

        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);
        $super = User::factory()->superadmin()->create();

        foreach ([$coordinacion, $lider, $super] as $usuario) {
            $this->parado($usuario, $this->estabilizacion);
            foreach (['view', 'descargar', 'reabrir'] as $habilidad) {
                $this->assertFalse($this->puede($usuario, $habilidad, $cierre), "otro componente: $habilidad");
            }
        }

        foreach ([$lider, $super] as $usuario) {
            $this->parado($usuario, $this->basica);
            $this->assertTrue($this->puede($usuario, 'reabrir', $cierre), 'Control: parado en su componente, sí.');
            foreach (['view', 'descargar', 'reabrir'] as $habilidad) {
                $this->assertFalse($this->puede($usuario, $habilidad, $ajeno), "otra dependencia: $habilidad");
            }
        }
    }

    public function test_doc30_ca20_sin_modulo_encendido_lo_niega_todo_incluido_el_superadministrador(): void
    {
        $calle = $this->componente($this->dependencia, 'Calle', 'calle', AccesoPorComponenteSeeder::MODULOS_CALLE);
        $cierre = Cierre::factory()->en(Sede::factory()->en($calle)->create())->create();

        foreach ([$this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $calle), User::factory()->superadmin()->create()] as $usuario) {
            $this->parado($usuario, $calle);
            foreach (array_keys(self::POR_ROL) as $habilidad) {
                $this->assertFalse($this->puede($usuario, $habilidad, $this->argumento($habilidad, $cierre)), $habilidad);
            }
        }
    }

    public function test_doc30_ca25_la_policy_no_tiene_actualizar_ni_borrar_y_el_modelo_no_se_llena_en_masa(): void
    {
        $cierre = Cierre::factory()->en($this->sede)->create();
        $super = $this->parado(User::factory()->superadmin()->create(), $this->basica);

        foreach (['update', 'delete', 'forceDelete', 'restore'] as $habilidad) {
            $this->assertFalse($this->puede($super, $habilidad, $cierre), $habilidad);
        }
        $this->assertFalse(in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive(Cierre::class), true));
        $this->assertSame([], (new Cierre)->getFillable());
        $this->assertEmpty(array_filter(Route::getRoutes()->getRoutes(), fn ($ruta) => str_contains($ruta->uri(), 'cierres')
            && array_diff($ruta->methods(), ['GET', 'HEAD'])));
    }

    public function test_doc30_ca25_el_cierre_solo_ve_los_de_su_dependencia_y_componente(): void
    {
        $propio = Cierre::factory()->en($this->sede)->create();
        $deOtroComponente = Cierre::factory()->en(Sede::factory()->en($this->estabilizacion)->create())->create();
        $otra = Dependencia::factory()->create();
        $ajeno = Cierre::factory()->en(Sede::factory()->en($this->componente($otra, 'Básica', 'basica'))->create())->create();

        $this->parado($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica), $this->basica);

        $this->assertSame([$propio->id], Cierre::pluck('id')->all());
        $this->assertNull(Cierre::find($deOtroComponente->id));
        $this->assertNull(Cierre::find($ajeno->id));
        $this->assertCount(3, Cierre::withoutGlobalScopes()->get());
    }

    public function test_doc30_ca20_nombre_del_periodo_en_espanol_y_estados_de_la_fabrica(): void
    {
        $this->assertSame('diciembre de 2026', Cierre::nombrePeriodo('2026-12'));
        $this->assertSame('enero de 2027', Cierre::nombrePeriodo('2027-01'));

        $vigente = Cierre::factory()->en($this->sede)->create();
        $reabierto = Cierre::factory()->en($this->sede)->reabierto()->create(['version' => 2]);
        $desactualizado = Cierre::factory()->en($this->sede)->desactualizado()->create(['version' => 3]);

        $this->assertNull($vigente->reabierto_en);
        $this->assertNull($vigente->desactualizado_en);
        $this->assertNotNull($reabierto->reabierto_en);
        $this->assertNull($reabierto->desactualizado_en);
        $this->assertNotNull($desactualizado->desactualizado_en);
        $this->assertSame($this->basica->id, $vigente->componente_id);
        $this->assertSame($this->dependencia->id, $vigente->dependencia_id);

        $this->assertSame(\Database\Factories\CierreFactory::BYTES, Storage::disk(config('repositorio.disco'))->get($vigente->ruta));
        $this->assertSame($this->sede->id, $vigente->sede->id);
    }

    public function test_doc30_ca25_el_indice_unico_impide_dos_versiones_iguales_del_mismo_periodo(): void
    {
        Cierre::factory()->en($this->sede)->create();

        Cierre::factory()->en($this->sede)->create(['periodo' => '2027-01']);
        Cierre::factory()->en($this->sede)->create(['version' => 2]);
        $otraSede = Sede::factory()->en($this->basica)->create();
        Cierre::factory()->en($otraSede)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        Cierre::factory()->en($this->sede)->create();
    }
}
