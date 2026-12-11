<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-26 CA-23 (UHC-20), casos de QA: sesiones guardadas, «Aplicar», filtros cruzados, otra dependencia. */
class UsuariosHcComponenteOEstadoCasosTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function activaEn(Componente $componente, UsuarioHc $persona): Estadia
    {
        return $this->dentroDe($componente, fn () => Estadia::factory()->en($componente)->activa()->create([
            'usuario_hc_id' => $persona->id, 'ingreso_en' => '2026-12-08 08:00:00',
        ]));
    }

    /** Clave de sesión que Filament usa para guardar los filtros de esta tabla. */
    private function claveDeFiltros(): string
    {
        $lista = Livewire::test(Listado::class);

        return (fn () => $this->getTableFiltersSessionKey())->call($lista->instance());
    }

    public function test_doc26_ca23_sesion_con_la_clave_vieja_del_filtro_no_da_error_ni_filtra(): void
    {
        $en = UsuarioHc::factory()->en($this->basica)->create();
        $otra = UsuarioHc::factory()->en($this->estabilizacion)->create();
        $clave = $this->claveDeFiltros();

        foreach ([(string) $this->basica->id, ['x' => 'y']] as $valor) {
            session()->put($clave, ['componente_registro_id' => ['value' => $valor]]);

            Livewire::test(Listado::class)
                ->assertOk()
                ->assertCanSeeTableRecords([$en, $otra]);
        }
    }

    public function test_doc26_ca23_sesion_con_un_componente_que_ya_no_se_ofrece_se_limpia(): void
    {
        // Un componente que perdió el módulo después de guardar el filtro: ya no se ofrece.
        // 'modulos' no es asignable en bloque (solo lo cambia el superadministrador): forceFill.
        $clave = $this->claveDeFiltros();
        $this->estabilizacion->forceFill(['modulos' => ['ingresos_egresos']])->save();
        $this->assertArrayNotHasKey($this->estabilizacion->id, Listado::componentesConElModulo());
        session()->put($clave, ['componente_activo_id' => ['value' => (string) $this->estabilizacion->id]]);

        $lista = Livewire::test(Listado::class)->assertOk();

        $this->assertNull(data_get($lista->get('tableFilters'), 'componente_activo_id.value'));
        $this->assertNull(data_get(session($clave), 'componente_activo_id.value'));
    }

    public function test_doc26_ca23_aplicar_valores_raros_los_quita_sin_error(): void
    {
        // El camino de la pantalla: los filtros esperan «Aplicar» (applyTableFilters), no updatedTableFilters.
        $lista = Livewire::test(Listado::class)
            ->set('tableDeferredFilters.componente_activo_id.value', ['x' => 'y'])
            ->set('tableDeferredFilters.estado_ingreso.value', 'raro')
            ->call('applyTableFilters')
            ->assertOk()
            ->assertCanSeeTableRecords([$this->persona]);

        foreach (['tableFilters', 'tableDeferredFilters'] as $propiedad) {
            $this->assertNull(data_get($lista->get($propiedad), 'componente_activo_id.value'));
            $this->assertNull(data_get($lista->get($propiedad), 'estado_ingreso.value'));
        }
    }

    public function test_doc26_ca23_ordenar_por_la_columna_nueva_no_da_error(): void
    {
        Livewire::test(Listado::class)
            ->set('tableSort', 'componente_o_estado')
            ->assertOk();
    }

    public function test_doc26_ca23_con_una_activa_y_una_egresada_muestra_la_activa(): void
    {
        $persona = UsuarioHc::factory()->en($this->basica)->create();
        $this->dentroDe($this->basica, fn () => Estadia::factory()->en($this->basica)->egresada()->create(['usuario_hc_id' => $persona->id]));
        $this->activaEn($this->estabilizacion, $persona);

        Livewire::test(Listado::class)
            ->assertTableColumnStateSet('componente_o_estado', 'Estabilización', $persona)
            ->filterTable('estado_ingreso', 'inactivos')
            ->assertCanNotSeeTableRecords([$persona])
            ->filterTable('estado_ingreso', 'activos')
            ->assertCanSeeTableRecords([$persona]);
    }

    public function test_doc26_ca23_filtro_de_estado_y_de_componente_se_cruzan(): void
    {
        $enEstab = UsuarioHc::factory()->en($this->basica)->create();
        $this->activaEn($this->estabilizacion, $enEstab);
        $enBasica = UsuarioHc::factory()->en($this->basica)->create();
        $this->activaEn($this->basica, $enBasica);

        Livewire::test(Listado::class)
            ->filterTable('componente_activo_id', $this->estabilizacion->id)
            ->filterTable('estado_ingreso', 'activos')
            ->assertCanSeeTableRecords([$enEstab])
            ->assertCanNotSeeTableRecords([$enBasica])
            ->filterTable('estado_ingreso', 'inactivos')
            ->assertCountTableRecords(0);
    }

    public function test_doc26_ca23_una_persona_de_otra_dependencia_no_aparece_en_inactivos(): void
    {
        $otra = Dependencia::factory()->create();
        $ajeno = Componente::factory()->create(['dependencia_id' => $otra->id, 'slug' => 'qa-ajeno', 'modulos' => ['usuarios_hc', 'ingresos_egresos']]);
        $ajena = UsuarioHc::factory()->en($ajeno)->create();
        $this->dentroDe($ajeno, fn () => Estadia::factory()->en($ajeno)->activa()->create(['usuario_hc_id' => $ajena->id]));
        $mia = UsuarioHc::factory()->en($this->basica)->create();

        Livewire::test(Listado::class)
            ->filterTable('estado_ingreso', 'inactivos')
            ->assertCanSeeTableRecords([$mia])
            ->assertCanNotSeeTableRecords([$ajena]);
    }

    public function test_doc26_ca23_lectura_filtra_por_otro_componente_de_su_dependencia(): void
    {
        // La lista muestra todas las fichas de la dependencia a todos los roles (spec §1 y §6.1).
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        $deEstab = UsuarioHc::factory()->en($this->estabilizacion)->create();
        $this->activaEn($this->estabilizacion, $deEstab);

        Livewire::test(Listado::class)
            ->filterTable('componente_activo_id', $this->estabilizacion->id)
            ->assertCanSeeTableRecords([$deEstab])
            ->assertCanNotSeeTableRecords([$this->persona]);
    }
}
