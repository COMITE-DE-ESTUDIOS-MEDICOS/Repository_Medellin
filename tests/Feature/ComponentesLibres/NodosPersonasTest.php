<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\Turnos\CargaMasivaCasosController as CargaCasos;
use App\Http\Controllers\Admin\Turnos\CargaMasivaColaboradoresController as CargaPersonas;
use App\Http\Requests\GuardarColaboradorRequest;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Nodo;
use App\Models\User;
use App\Services\ContextoDependencia;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** DOC-37, CLI-14 (CA-18, CA-19): el nodo de la persona de campo y de las cargas masivas solo se pide si el componente usa nodos. */
class NodosPersonasTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private User $admin;

    private Componente $con;

    private Componente $sin;

    private Nodo $nodo;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->dependencia = Dependencia::factory()->create();
        $this->con = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Con nodos']);
        $this->sin = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Sin nodos']);
        $this->nodo = Nodo::factory()->create(['componente_id' => $this->con->id, 'nombre' => 'Nodo 1']);
        $this->admin = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
    }

    /** Administración trabaja en un componente a la vez: el de la sesión. */
    private function como(Componente $componente)
    {
        return $this->actingAs($this->admin)->withSession(['componente_id' => $componente->id]);
    }

    private function alta(Componente $componente, array $extra = [])
    {
        return $this->como($componente)->post(route('admin.turnos.colaboradores.store'), $extra + [
            'documento' => '1020304050', 'nombre' => 'Laura Pérez', 'componente_id' => $componente->id, 'cargo' => 'Monitor',
        ]);
    }

    public function test_doc37_ca18_el_formulario_de_personas_no_pide_nodo_sin_nodos(): void
    {
        $this->alta($this->sin)->assertSessionHasNoErrors();

        $this->assertNull(Colaborador::withoutGlobalScopes()->where('documento', '1020304050')->sole()->nodo_id);
        $this->como($this->sin)->get(route('admin.turnos.colaboradores.create'))->assertOk()->assertSee('data-obligatorio-con-opciones', false);
    }

    public function test_doc37_ca18_una_peticion_a_mano_con_un_nodo_ajeno_o_inactivo_no_se_guarda(): void
    {
        $inactivo = Nodo::factory()->create(['componente_id' => $this->sin->id, 'activo' => false]);

        $this->alta($this->sin, ['nodo_id' => $this->nodo->id])->assertSessionHasErrors('nodo_id');
        $this->alta($this->sin, ['nodo_id' => $inactivo->id])->assertSessionHasErrors('nodo_id');
        $this->assertSame(0, Colaborador::withoutGlobalScopes()->count());
    }

    public function test_doc37_ca18_editar_sin_nodos_activos_conserva_el_nodo_o_lo_deja_en_null_al_cambiar_de_componente(): void
    {
        $viejo = Nodo::factory()->create(['componente_id' => $this->sin->id, 'activo' => false]);
        $ajeno = Nodo::factory()->create(['componente_id' => $this->sin->id, 'activo' => false]);
        $persona = Colaborador::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->sin->id, 'nodo_id' => $viejo->id, 'cargo' => 'Monitor',
        ]);
        $editar = fn (Componente $c, array $extra = []) => $this->como($this->sin)->put(route('admin.turnos.colaboradores.update', $persona), $extra + [
            'documento' => $persona->documento, 'nombre' => 'Otro nombre', 'componente_id' => $c->id, 'cargo' => 'Monitor', 'nodo_id' => '',
        ]);

        $editar($this->sin)->assertSessionHasNoErrors();
        $this->assertSame($viejo->id, $persona->fresh()->nodo_id);

        $editar($this->sin, ['nodo_id' => $ajeno->id])->assertSessionHasNoErrors();
        $this->assertSame($viejo->id, $persona->fresh()->nodo_id);

        // Pasarla a otro componente (la sesión no lo permite, la regla debe responder igual): queda sin nodo.
        $otro = Componente::factory()->create(['dependencia_id' => $this->dependencia->id]);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        $peticion = GuardarColaboradorRequest::create('/c/1', 'PUT', [
            'documento' => $persona->documento, 'nombre' => 'X', 'componente_id' => $otro->id, 'cargo' => 'Monitor', 'nodo_id' => $viejo->id,
        ]);
        $peticion->setUserResolver(fn () => $this->admin);
        $ruta = new class($persona) extends Route
        {
            public function __construct(private $persona) {}

            public function parameter($name, $default = null)
            {
                return $this->persona;
            }
        };
        $peticion->setRouteResolver(fn () => $ruta);
        $peticion->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        $this->assertNull($peticion->validated()['nodo_id']);
    }

    public function test_doc37_ca19_con_nodos_activos_el_nodo_de_la_persona_sigue_siendo_obligatorio(): void
    {
        $this->alta($this->con)->assertSessionHasErrors('nodo_id');
        $this->alta($this->con, ['nodo_id' => $this->nodo->id])->assertSessionHasNoErrors();
    }

    public function test_doc37_ca18_la_carga_masiva_de_personas_acepta_la_celda_vacia_solo_sin_nodos(): void
    {
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'carga'), 'Personas', CargaPersonas::ENCABEZADOS, [
            [1017234567, 'Ana Restrepo', 'Sin nodos', null, 'Monitor'],
            [1017234568, 'Luis Gómez', 'Sin nodos', null, 'Monitor'],
        ]);

        $this->como($this->sin)->post(route('admin.turnos.colaboradores.carga.importar'), ['archivo' => $this->excel($ruta)])
            ->assertSessionMissing('carga_errores');

        $this->assertSame(2, Colaborador::withoutGlobalScopes()->whereNull('nodo_id')->count());
    }

    public function test_doc37_ca19_la_carga_masiva_de_personas_sigue_exigiendo_el_nodo_con_nodos_y_si_se_escribe(): void
    {
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'carga'), 'Personas', CargaPersonas::ENCABEZADOS, [
            [1017234567, 'Sin celda', 'Con nodos', null, 'Monitor'],
            [1017234568, 'Nodo que no existe', 'Con nodos', 'Nodo 9', 'Monitor'],
        ]);

        $this->como($this->con)->post(route('admin.turnos.colaboradores.carga.importar'), ['archivo' => $this->excel($ruta)])
            ->assertSessionHas('carga_errores', fn (array $e) => count($e) === 2 && str_contains($e[0], 'Fila 2') && str_contains($e[1], 'Fila 3'));

        $this->assertSame(0, Colaborador::withoutGlobalScopes()->count());
    }

    public function test_doc37_ca18_y_ca19_la_carga_masiva_de_casos_pide_nodo_solo_si_el_componente_lo_usa(): void
    {
        Colaborador::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->sin->id, 'documento' => '1017000111']);
        $fila = fn (string $componente, ?string $nodo) => [
            $componente, 'Habitante de calle requiere traslado.', 'alcaldia', null, 5, 'Parque de Castilla',
            '13/11/2026 14:30', '13/11/2026 16:00', $nodo, 1017000111, 'Se trasladó a la persona al centro día.', 'Sí', null, null,
        ];
        $subir = fn (Componente $componente, array $filas) => $this->como($componente)->post(route('admin.turnos.derivaciones.carga.importar'), [
            'archivo' => $this->excel(Xlsx::guardar(tempnam(sys_get_temp_dir(), 'casos'), 'Casos', CargaCasos::ENCABEZADOS, $filas)),
        ]);
        // Los errores de imagen de estas filas no importan: se cuentan solo los del nodo.
        $delNodo = fn (array $e) => array_values(array_filter($e, fn ($m) => str_contains($m, 'nodo')));

        $subir($this->sin, [$fila('sin nodos', null), $fila('sin nodos', 'Nodo 1')])
            ->assertSessionHas('carga_errores', fn (array $e) => count($delNodo($e)) === 1 && str_contains($delNodo($e)[0], 'Fila 3'));
        $subir($this->con, [$fila('con nodos', null)])
            ->assertSessionHas('carga_errores', fn (array $e) => count($delNodo($e)) === 1 && str_contains($delNodo($e)[0], 'Fila 2'));
    }

    private function excel(string $ruta): UploadedFile
    {
        return new UploadedFile($ruta, 'carga.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
