<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Componente;
use App\Models\Estadia;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\RegistroEstadias;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/**
 * UHC-22 (DOC-26 CA-27, plan D7): casos de borde de la QA (roles, componente sin módulo, dirección manipulada, carrera).
 */
class UsuariosHcRegistrarIngresoCasosTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function parametros(UsuarioHc $persona, string $componente = 'estadias'): array
    {
        return ['tableAction' => 'registrarIngreso', 'tableActionArguments' => ['usuario_hc' => $persona->id], 'actionComponent' => $componente];
    }

    private function activaEn(Componente $componente, UsuarioHc $persona): Estadia
    {
        return $this->dentroDe($componente, fn () => Estadia::factory()->en($componente)->activa()->create([
            'usuario_hc_id' => $persona->id, 'ingreso_en' => '2026-12-08 08:00:00',
        ]));
    }

    private function datosIngresoForm(UsuarioHc $persona): array
    {
        return [
            'usuario_hc_id' => $persona->id,
            'sede_id' => $this->sede->id,
            'ingreso_en' => '2026-12-09T10:00',
            'procedencia' => 'estabilizacion',
        ];
    }

    /** Control: Edición por la URL sí abre la ventana (si esto falla, los negativos no prueban nada). */
    public function test_doc26_ca27_control_edicion_por_url_abre_la_ventana(): void
    {
        Livewire::withQueryParams($this->parametros($this->persona))
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'registrarIngreso');
    }

    /** Hipótesis: el superadministrador parado en un componente sin el módulo no debe ver el enlace. */
    public function test_doc26_ca27_superadmin_en_componente_sin_modulo_no_ve_la_accion(): void
    {
        $soloHc = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Solo HC', 'slug' => 'solo-hc', 'modulos' => ['usuarios_hc'],
        ]);
        $super = User::factory()->create(['es_superadmin' => true]);
        $this->como($super, $soloHc);

        Livewire::test(Listado::class)->assertSuccessful()
            ->assertActionHidden(TestAction::make('registrarIngreso')->table($this->persona));
    }

    /** Hipótesis: el coordinador líder (Administración) parado en un componente sin el módulo. */
    public function test_doc26_ca27_lider_administracion_en_componente_sin_modulo_no_ve_la_accion(): void
    {
        $soloHc = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Solo HC', 'slug' => 'solo-hc', 'modulos' => ['usuarios_hc'],
        ]);
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia, $soloHc), $soloHc);

        Livewire::test(Listado::class)->assertSuccessful()
            ->assertActionHidden(TestAction::make('registrarIngreso')->table($this->persona));
    }

    /** Control: el superadministrador parado en Básica (con módulo) sí ve el enlace. */
    public function test_doc26_ca27_superadmin_en_componente_con_modulo_ve_la_accion(): void
    {
        $super = User::factory()->create(['es_superadmin' => true]);
        $this->como($super);

        Livewire::test(Listado::class)->assertActionVisible(TestAction::make('registrarIngreso')->table($this->persona));
    }

    /** Hipótesis: Lectura no debe poder abrir la ventana por la URL. */
    public function test_doc26_ca27_lectura_por_url_no_abre_la_ventana(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        Livewire::withQueryParams($this->parametros($this->persona))
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions', []);
    }

    /** Hipótesis: el servicio rechaza el guardado de Lectura aunque se llegue a él. */
    public function test_doc26_ca27_lectura_no_puede_guardar_un_ingreso_en_el_servicio(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        $this->expectException(AuthorizationException::class);
        app(RegistroEstadias::class)->registrarIngreso($this->datosIngresoForm($this->persona));
    }

    /**
     * Carrera (plan D7): la persona estaba libre al abrir la ventana; mientras está abierta,
     * entra en otro componente. El servidor debe rechazar el guardado y no crear nada.
     */
    public function test_doc26_ca27_carrera_persona_con_activa_despues_de_abrir_la_ventana_se_rechaza(): void
    {
        $componente = Livewire::withQueryParams($this->parametros($this->persona))
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'registrarIngreso');

        $this->activaEn($this->estabilizacion, $this->persona);

        $componente->set('mountedActions.0.data', $this->datosIngresoForm($this->persona))
            ->call('callMountedAction')
            ->assertNotified('No se guardó');

        $this->assertSame(1, Estadia::query()->withoutGlobalScope(\App\Models\Scopes\ComponenteScope::class)->count());
    }

    /** Solo un entero positivo elige persona: texto, «1 OR 1=1», «1abc», « 1», 0, -1 y arreglos no (ni en MySQL). */
    public function test_doc26_ca27_url_que_no_es_un_entero_no_elige_persona(): void
    {
        foreach (['abc', '1 OR 1=1', '1abc', ' 1', '0', '-1', '1.0', ['1'], [['x' => 1]]] as $valor) {
            Livewire::withQueryParams([
                'tableAction' => 'registrarIngreso',
                'tableActionArguments' => ['usuario_hc' => $valor],
                'actionComponent' => 'estadias',
            ])->test(Estadias::class)->call('mountDefaultActions')
                ->assertSet('mountedActions.0.name', 'registrarIngreso')
                ->assertSchemaStateSet(['usuario_hc_id' => null])
                ->assertNotified('Elige la persona');
        }
    }

    /** Sin persona en la dirección (el botón de la pantalla): ni persona ni aviso. */
    public function test_doc26_ca27_sin_persona_en_la_direccion_no_avisa(): void
    {
        Livewire::test(Estadias::class)
            ->mountAction('registrarIngreso')
            ->assertSchemaStateSet(['usuario_hc_id' => null])
            ->assertNotNotified('Elige la persona');
    }

    /** Hipótesis: una fallecida por la URL deja el campo vacío (con la ventana abierta). */
    public function test_doc26_ca27_url_fallecida_abre_la_ventana_con_campo_vacio(): void
    {
        $fallecida = UsuarioHc::factory()->en($this->basica)->create(['estado_vital' => UsuarioHc::FALLECIDA]);

        Livewire::withQueryParams($this->parametros($fallecida))
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'registrarIngreso')
            ->assertSchemaStateSet(['usuario_hc_id' => null]);
    }

    /**
     * Hipótesis: los negativos de UHC-22 pasan aunque la ventana no se abra. Si esta prueba
     * pasa, el «null» de un negativo no demuestra que la ventana se abrió.
     */
    public function test_doc26_ca27_otro_action_component_no_abre_la_ventana(): void
    {
        $fallecida = UsuarioHc::factory()->en($this->basica)->create(['estado_vital' => UsuarioHc::FALLECIDA]);

        Livewire::withQueryParams($this->parametros($fallecida, 'otro-componente'))
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions', [])
            ->assertSchemaStateSet(['usuario_hc_id' => null]);
    }

    /** Un id ajeno enviado en el formulario (no por la URL) debe rechazarse en el servidor. */
    public function test_doc26_ca27_id_de_otra_dependencia_en_el_formulario_no_se_guarda(): void
    {
        $ajena = UsuarioHc::factory()->create();

        try {
            app(RegistroEstadias::class)->registrarIngreso($this->datosIngresoForm($ajena));
        } catch (\Throwable) {
            // 404 por el scope de dependencia es un rechazo válido.
        }

        $this->assertSame(0, Estadia::where('usuario_hc_id', $ajena->id)->count());
    }
}
