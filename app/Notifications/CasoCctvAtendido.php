<?php

namespace App\Notifications;

use App\Enums\RolDependencia;
use App\Models\CasoCctv;
use App\Models\Dependencia;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notificaciones;

/**
 * DOC-33 (CA-32): una persona de campo atendió un caso por el enlace. Se avisa a los
 * responsables de Seguridad CCTV, a la Coordinación del componente del caso y al coordinador líder.
 */
class CasoCctvAtendido extends Notification
{
    public function __construct(protected CasoCctv $caso) {}

    public static function enviar(CasoCctv $caso): void
    {
        $quienes = Dependencia::find($caso->dependencia_id)
            ?->usuariosDelComponente($caso->componente_id)
            ->where(fn ($q) => $q
                ->whereIn('dependencia_usuario.rol', [RolDependencia::Coordinacion->value, RolDependencia::Administracion->value])
                // La casilla solo vale con Edición (spec §2): Lectura con la casilla no recibe el aviso.
                ->orWhere(fn ($q) => $q->where('dependencia_usuario.responsable_cctv', 1)
                    ->where('dependencia_usuario.rol', RolDependencia::Edicion->value)))
            ->where('activo', true)
            ->get();

        if ($quienes?->isNotEmpty()) {
            Notificaciones::send($quienes, new self($caso));
        }
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'caso_cctv_id' => $this->caso->id,
            'mensaje' => "Caso CCTV n.º {$this->caso->numero} atendido por {$this->caso->nombre}",
            'url' => route('admin.turnos.cctv.show', $this->caso, false),
        ];
    }
}
