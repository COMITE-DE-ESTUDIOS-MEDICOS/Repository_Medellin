<?php

namespace App\Enums;

/** Resultado de cambiar la contraseña en Authentik (DOC-35). Los mensajes son fijos: nunca el texto de Authentik. */
enum ResultadoCambio: string
{
    case Ok = 'ok';
    case Identidad = 'identidad';
    case Rechazada = 'rechazada';
    case Fallo = 'fallo';

    public function mensaje(): string
    {
        return match ($this) {
            self::Ok => 'Tu contraseña quedó cambiada. Úsala desde ahora en todas las aplicaciones del Comité.',
            self::Identidad => 'No pudimos confirmar tu cuenta del Comité. Comunícate con tu coordinación.',
            self::Rechazada => 'Tu cuenta del Comité no aceptó esa contraseña. Prueba con otra más larga.',
            self::Fallo => 'No se pudo cambiar tu contraseña en este momento. Tu contraseña sigue siendo la misma. Inténtalo más tarde o avisa a tu coordinación.',
        };
    }

    /** ¿Cuenta para el límite de intentos? (el Fallo no es culpa de la persona) */
    public function cuentaComoFallo(): bool
    {
        return $this === self::Identidad || $this === self::Rechazada;
    }
}
