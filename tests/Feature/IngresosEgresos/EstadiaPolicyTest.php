<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\User;
use App\Services\ContextoDependencia;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** DOC-27 (IYE-03, plan D6): EstadiaPolicy y SedePolicy. */
class EstadiaPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** Lectura, Edición, Coordinación, Administración. */
    private const POR_ROL = [
        'viewAny' => [true, true, true, true],
        'view' => [false, true, true, true],
        'create' => [false, true, true, true],
        'registrarEgreso' => [false, true, true, true],
        'corregir' => [false, true, true, true],
        'pasarDelMes' => [false, false, true, true],
        'anular' => [false, false, true, true],
    ];

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $estabilizacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = $this->componente($this->dependencia, 'Básica', 'basica');
        $this->estabilizacion = $this->componente($this->dependencia, 'Estabilización', 'estabilizacion');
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

    private function puede(User $usuario, string $habilidad, mixed $argumento): bool
    {
        return Gate::forUser($usuario)->allows($habilidad, $argumento);
    }

    /** La clase donde el método no recibe registro. */
    private function argumento(string $habilidad, Estadia $estadia): Estadia|string
    {
        return in_array($habilidad, ['viewAny', 'create', 'pasarDelMes'], true) ? Estadia::class : $estadia;
    }

    public function test_doc27_ca18_lectura_ve_la_lista_y_nada_mas_edicion_ve_el_detalle(): void
    {
        $activa = Estadia::factory()->en($this->basica)->create();
        $egresada = Estadia::factory()->en($this->basica)->egresada()->create();
        $anulada = Estadia::factory()->en($this->basica)->anulada()->create();

        $roles = [RolDependencia::Lectura, RolDependencia::Edicion, RolDependencia::Coordinacion, RolDependencia::Administracion];
        foreach ($roles as $i => $rol) {
            $usuario = $this->parado($this->usuarioCon($rol, $this->dependencia, $this->basica), $this->basica);
            foreach (self::POR_ROL as $habilidad => $permitidos) {
                $this->assertSame($permitidos[$i], $this->puede($usuario, $habilidad, $this->argumento($habilidad, $activa)), "{$rol->value} $habilidad");
            }
            $this->assertSame($i >= 2, $this->puede($usuario, 'reabrir', $egresada), "{$rol->value} reabrir");
            $this->assertFalse($this->puede($usuario, 'reabrir', $activa), 'Reabrir pide una egresada.');
            $this->assertFalse($this->puede($usuario, 'registrarEgreso', $egresada), 'Egresar pide una activa.');
            $this->assertFalse($this->puede($usuario, 'corregir', $anulada), 'Una anulada no se corrige.');
            $this->assertFalse($this->puede($usuario, 'anular', $anulada), 'Una anulada no se anula otra vez.');
        }

        $super = $this->parado(User::factory()->superadmin()->create(), $this->basica);
        $this->assertTrue($this->puede($super, 'anular', $activa));
    }

    public function test_doc27_ca16_otro_componente_no_reabre_ni_anula_ni_ve_nada_aunque_el_rol_alcance(): void
    {
        $estadia = Estadia::factory()->en($this->basica)->egresada()->create();
        $super = User::factory()->superadmin()->create();
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);

        foreach ([$coordinacion, $lider, $super] as $usuario) {
            $this->parado($usuario, $this->estabilizacion);
            foreach (['view', 'registrarEgreso', 'corregir', 'reabrir', 'anular'] as $habilidad) {
                $this->assertFalse($this->puede($usuario, $habilidad, $estadia), $habilidad);
            }
        }

        $this->assertTrue($this->puede($lider, 'create', Estadia::class), 'Registrar en el componente donde está parado.');

        $this->parado($lider, $this->basica);
        $this->assertTrue($this->puede($lider, 'reabrir', $estadia), 'Control: parado en su componente, sí.');
    }

    public function test_doc27_ca32_la_policy_niega_todo_sobre_una_estadia_de_otra_dependencia(): void
    {
        $otra = Dependencia::factory()->create();
        $ajena = Estadia::factory()->en($this->componente($otra, 'Básica', 'basica'))->egresada()->create();
        $propia = Estadia::factory()->en($this->basica)->egresada()->create();

        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);

        foreach ([$lider, User::factory()->superadmin()->create()] as $usuario) {
            $this->parado($usuario, $this->basica);
            $this->assertTrue($this->puede($usuario, 'reabrir', $propia), 'Control: la propia sí.');
            foreach (['view', 'registrarEgreso', 'corregir', 'reabrir', 'anular'] as $habilidad) {
                $this->assertFalse($this->puede($usuario, $habilidad, $ajena), $habilidad);
            }
        }
    }

    public function test_doc27_ca21_calle_sin_modulo_lo_niega_todo_incluido_el_superadministrador(): void
    {
        $calle = $this->componente($this->dependencia, 'Calle', 'calle', AccesoPorComponenteSeeder::MODULOS_CALLE);
        $estadia = Estadia::factory()->en($calle)->egresada()->create();
        $sede = Sede::factory()->en($calle)->create();

        foreach ([$this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $calle), User::factory()->superadmin()->create()] as $usuario) {
            $this->parado($usuario, $calle);
            foreach ([...array_keys(self::POR_ROL), 'reabrir'] as $habilidad) {
                $this->assertFalse($this->puede($usuario, $habilidad, $this->argumento($habilidad, $estadia)), $habilidad);
            }
            $this->assertFalse($this->puede($usuario, 'viewAny', Sede::class));
            $this->assertFalse($this->puede($usuario, 'update', $sede));
        }
    }

    public function test_doc27_ca01_solo_el_superadministrador_gestiona_sedes_en_su_dependencia_y_componente(): void
    {
        $sede = Sede::factory()->en($this->basica)->create();
        $ajena = Sede::factory()->en($this->componente(Dependencia::factory()->create(), 'Básica', 'basica'))->create();
        $deOtroComponente = Sede::factory()->en($this->estabilizacion)->create();
        $habilidades = ['viewAny' => Sede::class, 'create' => Sede::class, 'view' => $sede, 'update' => $sede];

        foreach ([RolDependencia::Lectura, RolDependencia::Edicion, RolDependencia::Coordinacion, RolDependencia::Administracion] as $rol) {
            $usuario = $this->parado($this->usuarioCon($rol, $this->dependencia, $this->basica), $this->basica);
            foreach ($habilidades as $habilidad => $argumento) {
                $this->assertFalse($this->puede($usuario, $habilidad, $argumento), "{$rol->value} $habilidad");
            }
        }

        $super = $this->parado(User::factory()->superadmin()->create(), $this->basica);
        foreach ($habilidades as $habilidad => $argumento) {
            $this->assertTrue($this->puede($super, $habilidad, $argumento), $habilidad);
        }
        foreach ([$ajena, $deOtroComponente] as $sedeAjena) {
            $this->assertFalse($this->puede($super, 'view', $sedeAjena));
            $this->assertFalse($this->puede($super, 'update', $sedeAjena));
        }
    }

    public function test_doc27_ca32_sin_sesion_la_pantalla_pide_ingresar_y_con_rol_abre(): void
    {
        $this->get(route('ingresos-egresos.index'))->assertRedirect();

        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->actingAs($lectura)->get(route('ingresos-egresos.index'))->assertOk();
    }
}
