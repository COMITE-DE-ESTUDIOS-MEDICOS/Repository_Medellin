<?php

namespace App\Services;

use App\Models\Cierre;
use App\Models\Estadia;
use App\Models\Sede;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * DOC-30 (plan D3): rechaza un cambio que toque un mes cerrado de una sede. No consulta permisos:
 * nadie lo salta (PA-10). Se llama dentro de la transacción de quien escribe, para que el rechazo
 * lo deshaga todo.
 */
class CierresDePeriodo
{
    /**
     * @param  list<array{0: int, 1: CarbonInterface, 2: ?CarbonInterface}>  $tramos  [sede, desde, hasta): sin fin si hasta es null
     */
    public function exigirAbiertos(string $accion, ?Estadia $estadia, array $tramos): void
    {
        if ($tramos === []) {
            return;
        }
        $zona = config('repositorio.horario.zona');

        // Orden fijo por id: dos personas que cruzan sedes (A->B y B->A) no se bloquean entre sí.
        $sedes = Sede::whereIn('id', collect($tramos)->pluck(0)->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        // Lectura con bloqueo: en MySQL una normal vería la foto del inicio de la transacción (riesgo de CA-14).
        $cerrados = collect($tramos)->flatMap(function (array $tramo) use ($zona) {
            [$sedeId, $desde, $hasta] = $tramo;
            $desde = Carbon::instance($desde)->setTimezone($zona);
            // Hasta el último minuto del tramo: una salida a las 12:00 a. m. del día 1 no toca el mes anterior.
            $ultimo = $hasta && $hasta > $desde ? Carbon::instance($hasta)->setTimezone($zona)->subMinute() : ($hasta ? $desde : null);

            return Cierre::where('sede_id', $sedeId)->whereNull('reabierto_en')
                ->where('periodo', '>=', $desde->format('Y-m'))
                ->when($ultimo, fn ($q) => $q->where('periodo', '<=', $ultimo->format('Y-m')))
                ->lockForUpdate()->get();
        })->unique(fn (Cierre $c) => "{$c->sede_id}|{$c->periodo}")->sortBy(fn (Cierre $c) => "{$c->periodo}|{$c->sede_id}");

        if ($cerrados->isEmpty()) {
            return;
        }

        $nombres = $cerrados->map(fn (Cierre $c) => Cierre::nombrePeriodo($c->periodo).' de '.$sedes[$c->sede_id]->nombre);
        $uno = $nombres->count() === 1;

        throw ValidationException::withMessages(['periodo' => 'No se guardó: '.$nombres->join(', ', ' y ')
            .($uno ? ' está cerrado. Para cambiarlo, la coordinación tiene que reabrirlo.' : ' están cerrados. Para cambiarlos, la coordinación tiene que reabrirlos.')]);
    }
}
