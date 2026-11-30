<?php

namespace App\Notifications;

use App\Enums\RolDependencia;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notificaciones;

/**
 * DOC-26 (UHC-21, RN-38): se marcó «Fallecida» a una persona con estadía activa. No se egresa:
 * se avisa a la Coordinación del componente de la estadía y al coordinador líder (PA-16, ACC-10)
 * para que registren el egreso.
 */
class FallecidaConEstadiaActiva extends Notification
{
    public function __construct(protected UsuarioHc $ficha, protected Estadia $estadia) {}

    public static function enviar(UsuarioHc $ficha, Estadia $estadia): void
    {
        $quienes = Dependencia::find($ficha->dependencia_id)
            ?->usuariosDelComponente($estadia->componente_id)
            ->wherePivotIn('rol', [RolDependencia::Coordinacion->value, RolDependencia::Administracion->value])
            ->where('activo', true)
            ->get();

        if ($quienes?->isNotEmpty()) {
            Notificaciones::send($quienes, new self($ficha, $estadia));
        }
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'mensaje' => "{$this->ficha->nombre_completo} fue marcada como fallecida y sigue con estadía activa en {$this->estadia->componente?->nombre}: registra su egreso.",
            // Relativa; la ficha no tiene ruta todavía: va la lista.
            'url' => route('usuarios-hc.index', [], false),
        ];
    }
}
