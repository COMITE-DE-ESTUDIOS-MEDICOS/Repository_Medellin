<?php

namespace Tests\Feature\Cierres;

use App\Enums\AccionAuditoria;
use App\Livewire\IngresosEgresos\Sedes;
use App\Models\Auditoria;
use App\Models\Cierre;
use App\Models\SedeCapacidad;
use App\Models\User;
use App\Services\SedesIngresos;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-30 (CIE-07, plan D9): «Cambiar capacidad» no toca un mes cerrado, ni para el superadministrador. */
class CapacidadPeriodoCerradoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private Cierre $diciembre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::parse('2027-01-10 15:00', 'America/Bogota'));
        $this->diciembre = Cierre::factory()->en($this->sede)->create();
        $this->como(User::factory()->superadmin()->create());
    }

    private function cambiar(int $capacidad, string $desde): void
    {
        app(SedesIngresos::class)->cambiarCapacidad($this->sede->id, $capacidad, $desde, 'Ajuste');
    }

    private function filas(): array
    {
        return [SedeCapacidad::count(), Auditoria::where('accion', AccionAuditoria::SedeGuardada->value)->count()];
    }

    public function test_doc30_ca10_la_capacidad_de_un_mes_cerrado_no_cambia_ni_para_el_superadministrador(): void
    {
        $antes = $this->filas();

        // Vigencia en diciembre (cerrado) y vigencia anterior que lo cubre por no tener siguiente.
        foreach (['2026-12-15', '2026-11-01'] as $desde) {
            $this->assertRechazo(fn () => $this->cambiar(30, $desde), 'periodo', 'No se guardó: diciembre de 2026 de San Cristóbal está cerrado');
        }
        $this->assertSame($antes, $this->filas());
        $this->assertSame(20, $this->sede->capacidadEn(Carbon::parse('2026-12-15')));

        // El aviso llega a la acción de Filament sin error.
        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('cambiarCapacidad')->table($this->sede), ['capacidad' => 30, 'vigente_desde' => '2026-12-15', 'motivo' => 'Ajuste'])
            ->assertNotified('No se guardó');
        $this->assertSame($antes, $this->filas());

        // Misma capacidad que la vigente: no cambia ningún día (P-01).
        $this->cambiar(20, '2026-12-15');
        $this->assertSame([$antes[0] + 1, $antes[1] + 1], $this->filas());

        // Una vigencia solo en meses abiertos (la siguiente la corta antes de diciembre) se acepta.
        $this->cambiar(20, '2026-11-20');
        $this->cambiar(25, '2026-11-01');
        $this->assertSame(25, $this->sede->capacidadEn(Carbon::parse('2026-11-10')));

        // Una vigencia desde enero (abierto) se acepta.
        $this->cambiar(50, '2027-01-05');
        $this->assertSame(50, $this->sede->capacidadEn(Carbon::parse('2027-01-06')));
    }

    public function test_doc30_ca10_un_periodo_reabierto_no_rechaza(): void
    {
        $this->diciembre->forceFill(['reabierto_por' => auth()->id(), 'reabierto_en' => now(), 'motivo_reapertura' => 'Ajuste'])->save();

        $this->cambiar(30, '2026-12-15');

        $this->assertSame(30, $this->sede->capacidadEn(Carbon::parse('2026-12-20')));
    }
}
