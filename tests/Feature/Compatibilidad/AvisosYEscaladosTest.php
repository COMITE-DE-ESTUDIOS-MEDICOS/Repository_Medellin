<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\Supervision;
use App\Models\User;
use App\Notifications\CasoAtendido;
use App\Notifications\DerivacionPendiente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** DOC-39 (CA-30, CA-40): consultas que PostgreSQL rechaza y MariaDB dejaba pasar. */
class AvisosYEscaladosTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca30_atender_retira_los_avisos_del_caso_en_postgresql(): void
    {
        Storage::fake(config('repositorio.disco'));
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id]);
        $nodo = Nodo::factory()->create(['componente_id' => $calle->id]);
        $persona = Colaborador::factory()->en($calle)->create(['documento' => '1017000111', 'nodo_id' => $nodo->id]);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(2)]);
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($calle)->conToken($token)->create(['tipo' => 'derivacion']);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $calle);
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia, $calle);

        // Ids que empiezan o terminan igual que el 5, que es el que se atiende (DC-004).
        foreach ([155, 51, 15, 5] as $i => $id) {
            $caso = (new Derivacion)->forceFill([
                'id' => $id, 'numero' => $i + 1, 'dependencia_id' => $dependencia->id, 'componente_id' => $calle->id,
                'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Requiere traslado.', 'ubicacion' => 'Parque',
                'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => now()->format('H:i'),
                'estado' => Derivacion::PENDIENTE, 'creado_por' => $editor->id,
            ]);
            $caso->save();
            DerivacionPendiente::enviar($caso);
        }

        $conAviso = fn (User $u) => $u->notifications()->where('type', DerivacionPendiente::class)
            ->get()->map(fn ($n) => $n->data['derivacion_id'])->sort()->values()->all();
        $this->assertSame([5, 15, 51, 155], $conAviso($editor));
        $this->assertSame([5, 15, 51, 155], $conAviso($coordinador));

        $this->post(route('derivacion.atender', ['token' => $token]), [
            'cedula' => '1017000111', 'numero' => '4', 'nodo_id' => $nodo->id,
            'gestion_realizada' => 'Se habló con el ciudadano y se trasladó al hogar de paso.', 'cumplio_requerimiento' => '1',
            'evidencia1' => $this->archivoJpg('uno.jpg'), 'evidencia2' => $this->archivoJpg('dos.jpg'), 'evidencia3' => $this->archivoJpg('tres.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(Derivacion::SOLUCIONADA, Derivacion::withoutGlobalScopes()->find(5)->estado);
        $this->assertSame([15, 51, 155], $conAviso($editor));
        $this->assertSame([15, 51, 155], $conAviso($coordinador));
        // El aviso de «atendido» del mismo caso sí queda, para quien lo creó.
        $this->assertSame(1, $editor->notifications()->where('type', CasoAtendido::class)->count());
    }

    public function test_ca30_tambien_retira_el_aviso_que_lleva_el_id_al_final(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion);
        foreach ([5, 15, 51] as $id) {
            $editor->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => DerivacionPendiente::class,
                'data' => ['mensaje' => 'Venció', 'derivacion_id' => $id],
            ]);
        }

        DerivacionPendiente::retirar((new Derivacion)->forceFill(['id' => 5]));

        $this->assertSame([15, 51], $editor->notifications()->get()->map(fn ($n) => $n->data['derivacion_id'])->sort()->values()->all());
    }

    public function test_ca40_la_analitica_cuenta_los_casos_escalados(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $calle);
        $persona = Colaborador::factory()->en($calle)->create();

        foreach ([true, true, false] as $escalado) {
            Supervision::create([
                'dependencia_id' => $dependencia->id, 'componente_id' => $calle->id,
                'supervisor_id' => $persona->id, 'supervisor_nombre' => $persona->nombre, 'supervisor_cedula' => $persona->documento,
                'dinamizador1_id' => $persona->id, 'visita_at' => now()->subHour(), 'descripcion_punto' => 'Visita',
                ...array_fill_keys(array_keys(Supervision::CRITERIOS), 4),
                'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => $escalado, 'recomendaciones' => 'Ninguna',
            ]);
        }

        $this->actingAs($editor)->get(route('admin.turnos.supervisiones.index'))
            ->assertOk()
            ->assertViewHas('analitica', fn (array $a) => $a['total'] === 3 && $a['escalados'] === 2);
    }
}
