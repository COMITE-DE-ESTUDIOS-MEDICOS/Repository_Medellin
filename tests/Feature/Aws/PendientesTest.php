<?php

namespace Tests\Feature\Aws;

use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Derivacion;
use App\Models\Marcacion;
use App\Services\ContextoDependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * DOC-39 (CA-12): programador:pendientes cuenta lo que las tareas harían al encenderlas, en todas
 * las dependencias, sin cambiar nada y sin datos personales.
 */
class PendientesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Carbon::setTestNow('2026-11-13 15:00:00');
    }

    public function test_ca12_sin_nada_pendiente_dice_cero_y_no_da_fechas(): void
    {
        $salida = $this->pendientes();

        $this->assertStringContainsString('Pendientes en todas las dependencias al 13/11/2026 3:00 p. m.', $salida);
        $this->assertStringContainsString('Casos de derivación vencidos sin aviso: 0', $salida);
        $this->assertStringContainsString('Entradas de turno abiertas ya vencidas: 0', $salida);
        $this->assertStringNotContainsString('antigu', $salida);
    }

    public function test_ca12_cuenta_los_casos_vencidos_sin_aviso_de_todas_las_dependencias(): void
    {
        [$uno, $otro] = [$this->componente(), $this->componente()];

        $this->caso($uno, '2026-11-12', '22:30');
        $this->caso($otro, '2026-11-13', '11:59');
        // Ninguno de estos lo avisaría la tarea.
        $this->caso($uno, '2026-11-13', '12:00'); // Justo en la meta de 180 minutos.
        $this->caso($uno, '2026-11-01', '08:00', ['ultimo_aviso_at' => '2026-11-01 12:00:00']);
        // Solucionado tarde y sin aviso: solo el estado lo deja fuera (RN-33).
        $this->caso($otro, '2026-11-01', '08:00', ['estado' => Derivacion::SOLUCIONADA, 'tiempo_respuesta_min' => 500]);
        $this->caso($otro, '2026-11-01', '08:00')->delete();

        $salida = $this->pendientes();

        $this->assertStringContainsString('Casos de derivación vencidos sin aviso: 2', $salida);
        $this->assertStringContainsString('El más antiguo se pidió el 12/11/2026 10:30 p. m.', $salida);
        $this->artisan('derivaciones:recordar')->expectsOutput('Avisos de casos vencidos: 2')->run();
    }

    public function test_ca12_cuenta_las_entradas_abiertas_ya_vencidas_de_todas_las_dependencias(): void
    {
        [$uno, $otro] = [$this->componente(), $this->componente()];

        $this->entrada($uno, '2026-11-11 06:05:00');
        $this->entrada($otro, '2026-11-13 05:00:00');
        // Todavía dentro del tope de 8 horas.
        $this->entrada($uno, '2026-11-13 08:00:00');
        // Con salida, o anulada: no está abierta.
        $cerrada = $this->entrada($uno, '2026-11-02 06:00:00');
        Marcacion::factory()->de($cerrada->colaborador)->salida()->create(['marcada_at' => '2026-11-02 14:00:00']);
        $this->entrada($otro, '2026-11-02 06:00:00', ['anulada_at' => now()]);

        $salida = $this->pendientes();

        $this->assertStringContainsString('Entradas de turno abiertas ya vencidas: 2', $salida);
        $this->assertStringContainsString('La más antigua se marcó el 11/11/2026 6:05 a. m.', $salida);
        $this->artisan('turnos:cerrar-abiertas')->expectsOutput('Turnos cerrados sin salida: 2')->run();
        // El cierre deja puesta una dependencia; en el servidor cada comando es un proceso aparte.
        $this->app->forgetInstance(ContextoDependencia::class);
        $this->assertStringContainsString('Entradas de turno abiertas ya vencidas: 0', $this->pendientes());
    }

    public function test_ca12_pendientes_solo_lee_y_no_muestra_datos_personales(): void
    {
        $componente = $this->componente();
        $persona = $this->entrada($componente, '2026-11-11 06:00:00')->colaborador;
        $this->caso($componente, '2026-11-11', '06:00', [
            'cedula' => $persona->documento, 'nombre' => $persona->nombre, 'ubicacion' => 'Cra. 65 #97-121',
        ]);

        DB::enableQueryLog();
        $salida = $this->pendientes();
        $consultas = array_column(DB::getQueryLog(), 'query');

        $this->assertNotEmpty($consultas);
        foreach ($consultas as $sql) {
            $this->assertStringStartsWith('select', strtolower($sql));
        }
        Notification::assertNothingSent();

        foreach ([$persona->nombre, $persona->documento, $persona->correo, $persona->telefono, 'Cra. 65'] as $dato) {
            $this->assertStringNotContainsString($dato, $salida);
        }
    }

    private function pendientes(): string
    {
        $this->assertSame(0, Artisan::call('programador:pendientes'));

        return Artisan::output();
    }

    /** Cada componente en su propia dependencia. */
    private function componente(): Componente
    {
        return Componente::factory()->conReglas(['horas_max_turno' => 8])->create();
    }

    private function entrada(Componente $componente, string $cuando, array $datos = []): Marcacion
    {
        return Marcacion::factory()->de(Colaborador::factory()->en($componente)->create())
            ->create(['marcada_at' => $cuando] + $datos);
    }

    private function caso(Componente $componente, string $fecha, string $hora, array $datos = []): Derivacion
    {
        return Derivacion::create($datos + [
            'dependencia_id' => $componente->dependencia_id, 'componente_id' => $componente->id,
            'entidad' => 'Alcaldía', 'descripcion' => 'Traslado.', 'ubicacion' => 'Castilla',
            'estado' => Derivacion::PENDIENTE, 'fecha_requerimiento' => $fecha, 'hora_requerimiento' => $hora,
        ]);
    }
}
