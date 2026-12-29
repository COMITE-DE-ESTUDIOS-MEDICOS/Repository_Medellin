<?php

namespace App\Console\Commands;

use App\Models\Derivacion;
use App\Services\Turnos\Marcador;
use Illuminate\Console\Command;

/**
 * DOC-39 (CA-12): antes de encender las tareas programadas, cuánto hay acumulado, para avisar a
 * Coordinación. Solo lee (no deja auditoría) y solo dice cuentas y fechas. Cuenta todas las
 * dependencias, con las mismas reglas que las tareas.
 */
class PendientesProgramador extends Command
{
    protected $signature = 'programador:pendientes';

    protected $description = 'Cuenta lo que harían de golpe las tareas programadas al encenderlas (solo lectura)';

    public function handle(Marcador $marcador): int
    {
        $casos = Derivacion::vencidasSinAviso();
        $entradas = $marcador->abiertasVencidas();

        $this->line('Pendientes en todas las dependencias al '.now()->fechaHora());
        $this->line("Casos de derivación vencidos sin aviso: {$casos->count()}");

        if ($casos->isNotEmpty()) {
            $this->line('  El más antiguo se pidió el '.$casos->map->requeridaAt()->min()->fechaHora());
        }

        $this->line("Entradas de turno abiertas ya vencidas: {$entradas->count()}");

        if ($entradas->isNotEmpty()) {
            $this->line('  La más antigua se marcó el '.$entradas->min('marcada_at')->fechaHora());
        }

        $this->line('Los avisos «No registró entrada» de las últimas 24 horas no se cuentan aquí: también salen en la primera corrida.');

        return self::SUCCESS;
    }
}
