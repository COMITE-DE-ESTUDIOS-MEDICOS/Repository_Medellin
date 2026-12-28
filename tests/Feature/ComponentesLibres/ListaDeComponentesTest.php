<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\RolDependencia;
use App\Livewire\Turnos\Componentes;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Nodo;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-37, CLI-05: la lista trae todos los componentes que cada quien puede ver (CA-32 a CA-34). */
class ListaDeComponentesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    private Componente $inactivo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $nuevo = fn (string $nombre, array $extra = []) => Componente::factory()->create(
            ['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'slug' => str($nombre)->slug()->toString()] + $extra,
        );
        $this->calle = $nuevo('Calle');
        $this->basica = $nuevo('Básica');
        $this->inactivo = $nuevo('Vieja', ['activo' => false]);
    }

    private function parado(User $usuario, Componente $componente): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($componente);
    }

    public function test_doc37_ca32_la_lista_muestra_todos_a_superadministrador_y_administracion_y_a_coordinacion_los_suyos(): void
    {
        // Antes de pararse en un componente: guardar en otro daría 403.
        $nodo = Nodo::factory()->create(['componente_id' => $this->basica->id]);
        Colaborador::factory()->en($this->basica, $nodo)->create();
        $ajeno = Componente::factory()->create(['nombre' => 'De otra dependencia']);
        $creado = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Mío', 'slug' => 'mio']);
        $deOtraPersona = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Ajeno', 'slug' => 'ajeno', 'creado_por' => User::factory()->create()->id]);

        // Superadministrador y Administración, parados en Calle: activos e inactivos, de esta dependencia.
        foreach ([User::factory()->superadmin()->create(), $this->usuarioCon(RolDependencia::Administracion, $this->dependencia)] as $usuario) {
            $this->parado($usuario, $this->calle);
            Livewire::test(Componentes::class)
                ->assertCanSeeTableRecords([$this->calle, $this->basica, $this->inactivo, $creado, $deOtraPersona])
                ->assertCanNotSeeTableRecords([$ajeno]);
        }

        // Coordinación: el suyo y los que creó; no los de otra persona ni los sin dueño.
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $creado->forceFill(['creado_por' => $coordinacion->id])->save();
        $this->parado($coordinacion, $this->calle);
        Livewire::test(Componentes::class)
            ->assertCanSeeTableRecords([$this->calle, $creado])
            ->assertCanNotSeeTableRecords([$this->basica, $this->inactivo, $deOtraPersona, $ajeno]);

        // Otra dependencia: no ve nada de esta.
        $otra = Dependencia::factory()->create();
        $deOtra = $this->usuarioCon(RolDependencia::Administracion, $otra);
        $this->actingAs($deOtra);
        app(ContextoDependencia::class)->establecer($otra);
        app(ContextoDependencia::class)->establecerComponente(Componente::withoutGlobalScopes()->where('dependencia_id', $otra->id)->first());
        Livewire::test(Componentes::class)
            ->assertCanNotSeeTableRecords([$this->calle, $this->basica, $this->inactivo, $creado]);

        // Sin filtro «Activo» al abrir, y las cantidades cuentan los de cada componente.
        $this->parado(User::factory()->superadmin()->create(), $this->calle);
        $prueba = Livewire::test(Componentes::class);
        $this->assertNull($prueba->get('tableFilters.activo.value'));
        $fila = $prueba->instance()->getTable()->getQuery()->whereKey($this->basica->id)->first();
        $this->assertSame([1, 1], [$fila->nodos_count, $fila->colaboradores_count]);
    }

    /** Quitar ComponenteScope no quita el borrado lógico ni la dependencia. */
    public function test_doc37_ca32_la_lista_no_muestra_eliminados(): void
    {
        $this->inactivo->delete();
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->assertCanSeeTableRecords([$this->calle, $this->basica])
            ->assertCanNotSeeTableRecords([$this->inactivo]);
    }

    public function test_doc37_ca33_ver_la_fila_no_abre_los_datos_de_otro_componente(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->basica->id]);
        $persona = Colaborador::factory()->en($this->basica, $nodo)->autoregistrado()->create(['nombre' => 'Persona Secreta']);

        $derivacion = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'numero' => 1,
            'creado_por' => User::factory()->create()->id, 'remitente' => 'alcaldia', 'entidad' => 'Alcaldía',
            'descripcion' => 'Requiere traslado.', 'ubicacion' => 'Calle 1', 'comuna' => 5,
            'estado' => Derivacion::PENDIENTE, 'fecha_requerimiento' => today()->toDateString(), 'hora_requerimiento' => '10:00',
        ]);
        $super = User::factory()->superadmin()->create();
        $this->parado($super, $this->calle);

        // La fila está a la vista, pero sin editar sus reglas ni abrir sus datos.
        Livewire::test(Componentes::class)
            ->assertCanSeeTableRecords([$this->basica])
            ->assertTableActionDisabled(EditAction::class, $this->basica)
            ->assertDontSee('Persona Secreta');

        $this->get(route('admin.turnos.colaboradores.show', $persona))->assertNotFound();
        $this->get(route('admin.turnos.colaboradores.edit', $persona))->assertNotFound();
        $this->get(route('admin.turnos.derivaciones.show', $derivacion))->assertNotFound();
        $this->assertFalse($super->can('update', $this->basica));

        // Coordinación ve el que creó, pero tampoco abre sus datos.
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $this->basica->forceFill(['creado_por' => $coordinacion->id])->save();
        $this->parado($coordinacion, $this->calle);
        Livewire::test(Componentes::class)->assertCanSeeTableRecords([$this->basica])->assertDontSee('Persona Secreta');
        $this->assertFalse($coordinacion->can('update', $this->basica));
        $this->get(route('admin.turnos.colaboradores.show', $persona))->assertNotFound();
    }

    public function test_doc37_ca34_al_crear_confirma_con_el_nombre_y_aparece_en_la_lista(): void
    {
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $this->parado($coordinacion, $this->calle);

        $prueba = Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'nodos' => []])
            ->assertHasNoFormErrors();

        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'intervencion')->sole();
        $prueba->assertCanSeeTableRecords([$nuevo]);
        $this->assertSame($this->calle->id, app(ContextoDependencia::class)->componenteId());
    }
}
