<?php

namespace App\Notifications;

use Carbon\Carbon;
use Illuminate\Notifications\Notification;

/** DOC-35: la persona cambió su contraseña. Aviso por la campana; nunca lleva la contraseña. */
class ContrasenaCambiada extends Notification
{
    public function __construct(protected Carbon $cuando) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $fecha = $this->cuando->copy()->locale('es')->translatedFormat('j \d\e F');

        return [
            'mensaje' => "Tu contraseña del Comité se cambió el {$fecha} a las {$this->cuando->hora()}. Si no fuiste tú, avisa de inmediato a tu coordinación.",
            'url' => route('perfil.edit', [], false),
        ];
    }
}
