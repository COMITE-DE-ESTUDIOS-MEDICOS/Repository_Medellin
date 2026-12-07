<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\Cierre;
use App\Models\Estadia;
use App\Models\Sede;
use App\Notifications\CierreDePeriodo;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * DOC-30 (plan D3): rechaza un cambio que toque un mes cerrado de una sede. No consulta permisos:
 * nadie lo salta (PA-10). Se llama dentro de la transacción de quien escribe, para que el rechazo
 * lo deshaga todo.
 */
class CierresDePeriodo
{
    public function __construct(private readonly Auditor $auditor) {}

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
        // Trae todas las versiones de los periodos tocados: las Cerradas rechazan, las reabiertas se marcan.
        $versiones = collect($tramos)->flatMap(function (array $tramo) use ($zona) {
            [$sedeId, $desde, $hasta] = $tramo;
            $desde = Carbon::instance($desde)->setTimezone($zona);
            // Hasta el último minuto del tramo: una salida a las 12:00 a. m. del día 1 no toca el mes anterior.
            $ultimo = $hasta && $hasta > $desde ? Carbon::instance($hasta)->setTimezone($zona)->subMinute() : ($hasta ? $desde : null);

            return Cierre::where('sede_id', $sedeId)
                ->where('periodo', '>=', $desde->format('Y-m'))
                ->when($ultimo, fn ($q) => $q->where('periodo', '<=', $ultimo->format('Y-m')))
                ->lockForUpdate()->get();
        })->unique('id');

        $cerrados = $versiones->whereNull('reabierto_en')->unique(fn (Cierre $c) => "{$c->sede_id}|{$c->periodo}")
            ->sortBy(fn (Cierre $c) => "{$c->periodo}|{$c->sede_id}");

        if ($cerrados->isEmpty()) {
            $this->marcarDesactualizados($versiones->whereNull('desactualizado_en'), $sedes, $accion, $estadia);

            return;
        }

        $nombres = $cerrados->map(fn (Cierre $c) => Cierre::nombrePeriodo($c->periodo).' de '.$sedes[$c->sede_id]->nombre);
        $uno = $nombres->count() === 1;

        throw ValidationException::withMessages(['periodo' => 'No se guardó: '.$nombres->join(', ', ' y ')
            .($uno ? ' está cerrado. Para cambiarlo, la coordinación tiene que reabrirlo.' : ' están cerrados. Para cambiarlos, la coordinación tiene que reabrirlos.')]);
    }

    /** Primer cambio tras reabrir (CA-18): marca las versiones que aún no lo están y avisa una vez por periodo. */
    private function marcarDesactualizados($versiones, $sedes, string $accion, ?Estadia $estadia): void
    {
        foreach ($versiones->groupBy(fn (Cierre $c) => "{$c->sede_id}|{$c->periodo}") as $grupo) {
            $grupo->each(fn (Cierre $c) => $c->forceFill(['desactualizado_en' => now(), 'desactualizado_accion' => $accion,
                'desactualizado_estadia_id' => $estadia?->id])->save());
            CierreDePeriodo::desactualizado($sedes[$grupo[0]->sede_id], $grupo[0]->periodo, $grupo);
        }
    }

    /** Reabre la versión vigente de un periodo (plan D5). Las anteriores y el archivo no se tocan. */
    public function reabrir(int $cierreId, string $motivo): Cierre
    {
        return DB::transaction(function () use ($cierreId, $motivo) {
            // Con scopes: otra dependencia u otro componente, 404. La sede se bloquea antes de releer.
            Sede::whereKey(Cierre::findOrFail($cierreId)->sede_id)->lockForUpdate()->firstOrFail();
            $cierre = Cierre::whereKey($cierreId)->lockForUpdate()->firstOrFail();

            // Doble envío: a quien puede verlo, un aviso en vez del 403.
            if ($cierre->reabierto_en !== null && Gate::allows('view', $cierre)) {
                throw ValidationException::withMessages(['periodo' => 'Este cierre ya se reabrió. Recarga para ver cómo quedó.']);
            }
            Gate::authorize('reabrir', $cierre);
            if (! auth()->user()->activo) {
                throw ValidationException::withMessages(['usuario' => 'Tu cuenta está desactivada: no se guardó nada.']);
            }

            $motivo = Str::trim($motivo);
            if ($motivo === '') {
                throw ValidationException::withMessages(['motivo' => 'Escribe el motivo de la reapertura.']);
            }
            if (Str::length($motivo) > 500) {
                throw ValidationException::withMessages(['motivo' => 'El motivo no puede pasar de 500 caracteres.']);
            }

            $cierre->forceFill(['reabierto_por' => auth()->id(), 'reabierto_en' => now(), 'motivo_reapertura' => $motivo])->save();

            $sede = $cierre->sede;
            $this->auditor->registrar(AccionAuditoria::CierreReabierto, $cierre,
                'Reabrió '.Cierre::nombrePeriodo($cierre->periodo)." de {$sede->nombre}",
                ['sede' => $sede->nombre, 'mes' => $cierre->periodo, 'version' => $cierre->version, 'motivo' => $motivo]);
            CierreDePeriodo::reabierto($cierre);

            return $cierre;
        });
    }
}
