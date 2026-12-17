<?php

namespace Tests\Feature\Postgres;

use App\Enums\RolDependencia;
use App\Livewire\Turnos\PuntosCriticos;
use App\Livewire\Usuarios;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\GrupoCustodia;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Sede;
use App\Models\TipoDocumento;
use App\Models\TipoTurno;
use App\Models\User;
use App\Services\ContextoDependencia;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-39 (PA-04, PA-05, PA-06): buscar, repetir y ordenar ignoran mayúsculas,
 * tildes y «ñ», como con `utf8mb4_unicode_ci` de MySQL. En PostgreSQL lo da la
 * intercalación `documenta_ci_ai` (migración de DOC-39); SQLite no distingue
 * las tildes y no se prueba.
 */
class IntercalacionTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite no ignora las tildes; se prueba en MySQL y PostgreSQL.');
        }

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle']);
    }

    private function como(User $usuario): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
    }

    public function test_ca01_los_buscadores_ignoran_mayusculas_y_tildes(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia);
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);

        Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Informe de José Peña']);
        Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Otro informe']);
        Colaborador::factory()->en($this->calle)->create(['nombre' => 'José Peña']);
        Colaborador::factory()->en($this->calle)->create(['nombre' => 'Carlos Gómez']);
        Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'cedula' => '1017000111',
            'nombre' => 'José Peña', 'cargo' => 'Monitor', 'nodo_id' => $nodo->id, 'fecha_requerimiento' => now()->toDateString(),
            'hora_requerimiento' => '10:00', 'entidad' => 'Policía Nacional', 'descripcion' => 'Traslado.',
            'ubicacion' => 'Castilla', 'estado' => Derivacion::PENDIENTE,
        ]);
        $this->usuarioCon(RolDependencia::Edicion, $this->dependencia)->update(['name' => 'José Peña']);
        PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Peña']);

        foreach (['jose', 'JOSE', 'josé', 'pena', 'PEÑA'] as $q) {
            $this->actingAs($coordinador);
            $this->get(route('documentos.index', ['q' => $q]))->assertOk()->assertSee('Informe de José Peña')->assertDontSee('Otro informe');
            $this->get(route('admin.turnos.colaboradores.index', ['q' => $q]))->assertOk()->assertSee('José Peña')->assertDontSee('Carlos Gómez');
            $this->get(route('admin.turnos.derivaciones.index', ['q' => $q]))->assertOk()->assertSee('José Peña');
        }

        // Filament: la tabla de usuarios (consulta propia) y la de puntos críticos (`searchable()` de la columna).
        $this->como($coordinador);
        foreach (['jose', 'JOSE', 'josé'] as $q) {
            Livewire::test(Usuarios::class)->searchTable($q)->assertSee('José Peña');
        }
        foreach (['pena', 'PEÑA', 'peña'] as $q) {
            Livewire::test(PuntosCriticos::class)->searchTable($q)->assertSee('Parque Peña');
        }
        Livewire::test(PuntosCriticos::class)->searchTable('zzz')->assertDontSee('Parque Peña');
    }

    public function test_ca02_los_signos_se_buscan_como_texto(): void
    {
        Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Ejecucion 50% del plan']);
        Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Archivo a_b final']);
        Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Archivo axb distinto']);
        Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Informe anual']);
        $this->actingAs($this->usuarioCon(RolDependencia::Lectura, $this->dependencia));

        $this->get(route('documentos.index', ['q' => '50%']))->assertOk()->assertSee('Ejecucion 50% del plan')->assertDontSee('Informe anual');
        $this->get(route('documentos.index', ['q' => 'a_b']))->assertOk()->assertSee('Archivo a_b final')->assertDontSee('Archivo axb distinto');
        $this->get(route('documentos.index', ['q' => '%']))->assertOk()->assertDontSee('Informe anual');
    }

    public function test_ca03_lo_repetido_sin_mayusculas_ni_tildes_se_rechaza(): void
    {
        $otro = fn (string $nombre) => Validator::make(['nombre' => $nombre], ['nombre' => [Rule::unique('tipos_documento', 'nombre')]])->fails();
        TipoDocumento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Resolución']);
        $this->assertTrue($otro('resolucion'));
        $this->assertTrue($otro('RESOLUCIÓN'));
        $this->assertFalse($otro('Circular'));

        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);
        $repetidos = [
            fn (string $n) => Sede::factory()->en($this->calle)->create(['nombre' => $n]),
            fn (string $n) => GrupoCustodia::create(['dependencia_id' => $this->dependencia->id, 'nombre' => $n]),
            fn (string $n) => PuntoCritico::create(['componente_id' => $this->calle->id, 'nodo_id' => $nodo->id, 'nombre' => $n]),
            fn (string $n) => TipoTurno::create(['componente_id' => $this->calle->id, 'codigo' => $n, 'nombre' => 'T', 'hora_inicio' => '05:00', 'hora_fin' => '13:00']),
            fn (string $n) => TipoDocumento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => $n, 'slug' => 's'.$n]),
            fn (string $n) => User::factory()->create(['email' => $n.'@correo.test']),
            fn (string $n) => User::factory()->create(['documento' => $n]),
            fn (string $n) => User::factory()->create(['usuario' => $n]),
        ];

        // La base lo garantiza aunque dos personas guarden a la vez: el índice único.
        foreach ($repetidos as $i => $crear) {
            $crear('Belén');
            try {
                DB::transaction(fn () => $crear('BELEN')); // punto de guardado: PostgreSQL aborta la transacción
                $this->fail("El repetido {$i} no se rechazó.");
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_ca04_el_orden_de_las_listas_no_cambia(): void
    {
        foreach (['Beatriz', 'andrés', 'Ángela', 'Ñandú', 'nora'] as $nombre) {
            Colaborador::factory()->en($this->calle)->create(['nombre' => $nombre]);
        }

        $orden = Colaborador::query()->orderBy('nombre')->pluck('nombre')->all();

        $this->assertSame(['andrés', 'Ángela', 'Beatriz'], array_slice($orden, 0, 3));
        // La «ñ» queda junto a la «n».
        $this->assertContains(array_slice($orden, 3), [['Ñandú', 'nora'], ['nora', 'Ñandú']]);
    }

    public function test_el_ingreso_compara_como_hoy(): void
    {
        User::factory()->create(['email' => 'Ana@Correo.test', 'documento' => '1017000111']);

        $this->assertNotNull(User::porIdentificador('ana@correo.test'));
        $this->assertNotNull(User::porIdentificador('1.017.000.111'));
    }
}
