<?php

namespace App\Notifications;

use App\Enums\RolDependencia;
use App\Models\Cierre;
use App\Models\Dependencia;
use App\Models\Sede;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as Notificaciones;

/**
 * DOC-30 (RN-38): avisos de cierres. «Reabierto» va al coordinador líder; «desactualizado»,
 * a la Coordinación del componente y al líder. Nunca a quien hizo la acción (P-03).
 */
class CierreDePeriodo extends Notification
{
    private function __construct(protected string $mensaje) {}

    public static function reabierto(Cierre $cierre): void
    {
        $lideres = Dependencia::find($cierre->dependencia_id)->usuarios()
            ->wherePivot('rol', RolDependencia::Administracion->value);

        self::enviar($lideres, new self(auth()->user()->name.' reabrió '.self::nombre($cierre->sede, $cierre->periodo).': '.$cierre->motivo_reapertura));
    }

    /** @param  Collection<int, Cierre>  $versiones  las que acaban de quedar desactualizadas */
    public static function desactualizado(Sede $sede, string $periodo, Collection $versiones): void
    {
        $v = $versiones->pluck('version')->sort()->map(fn ($n) => "v{$n}")->values();
        $quienes = Dependencia::find($sede->dependencia_id)->usuariosDelComponente($sede->componente_id)
            ->wherePivotIn('rol', [RolDependencia::Coordinacion->value, RolDependencia::Administracion->value]);

        self::enviar($quienes, new self('Cambió '.self::nombre($sede, $periodo).' después de cerrarlo: '
            .($v->count() === 1 ? "el cierre {$v[0]} quedó desactualizado" : 'los cierres '.$v->join(', ', ' y ').' quedaron desactualizados')));
    }

    private static function nombre(Sede $sede, string $periodo): string
    {
        return Cierre::nombrePeriodo($periodo).' de '.$sede->nombre;
    }

    private static function enviar($consulta, self $aviso): void
    {
        $quienes = $consulta->where('activo', true)->where('users.id', '<>', auth()->id())->get();

        if ($quienes->isNotEmpty()) {
            Notificaciones::send($quienes, $aviso);
        }
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        // ponytail: la pantalla «Cierres» llega con CIE-05; hasta entonces el aviso lleva a Ingresos y egresos.
        return ['mensaje' => $this->mensaje, 'url' => route('ingresos-egresos.index', [], false)];
    }
}
