<?php

namespace App\Services;

use App\Enums\ResultadoCambio;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cambia la contraseña de la propia persona en Authentik (DOC-35, plan D2).
 *
 * Es el ÚNICO lugar que lee `services.authentik.password_token`: separado de
 * AuthentikProvisioner a propósito, para que el aprovisionamiento nunca vea la
 * llave de cambio ni este servicio la de aprovisionamiento.
 *
 * Nunca lanza, nunca usa ->throw() y nunca registra la llave, la contraseña ni
 * el cuerpo de la respuesta: solo la causa corta.
 */
class AuthentikContrasena
{
    /** Patrón del cuerpo de un 400 de Authentik => frase en español. Se llena con lo que se vea en Pruebas (PWD-10). */
    public const MOTIVOS = [
        '/used before|recently used|history/i' => 'Tu cuenta del Comité no aceptó esa contraseña porque ya la usaste antes. Escribe otra.',
    ];

    /** Frase del último rechazo (400), o null si no es de la lista conocida. */
    public ?string $motivo = null;

    /** El texto fijo de por qué no se puede, o null si se puede. */
    public function motivoNoDisponible(User $usuario): ?string
    {
        if (blank(config('services.authentik.base_url')) || blank(config('services.authentik.password_token'))) {
            return 'El cambio de contraseña no está disponible en este servidor. Comunícate con el administrador.';
        }

        return blank($usuario->authentik_id)
            ? 'Tu cuenta todavía no está ligada a tu cuenta del Comité. Comunícate con tu coordinación.'
            : null;
    }

    /** El mensaje para la persona; el motivo conocido solo aplica a Rechazada. */
    public function mensaje(ResultadoCambio $resultado): string
    {
        return $resultado === ResultadoCambio::Rechazada && $this->motivo ? $this->motivo : $resultado->mensaje();
    }

    public function cambiar(User $usuario, string $nueva): ResultadoCambio
    {
        $this->motivo = null;

        // R1: set_password sin contraseña deja la cuenta sin contraseña usable.
        if (blank($nueva) || $this->motivoNoDisponible($usuario) !== null) {
            return $this->fallo($usuario, blank($nueva) ? 'contraseña vacía' : 'no disponible');
        }

        $url = '/api/v3/core/users/'.(int) $usuario->authentik_id.'/';

        try {
            $cuenta = $this->api()->get($url);

            if (! $cuenta->successful()) {
                return $this->fallo($usuario, 'HTTP '.$cuenta->status());
            }

            if (blank($usuario->documento) || $cuenta->json('username') !== (string) $usuario->documento) {
                $this->anotar($usuario, 'identidad');

                return ResultadoCambio::Identidad;
            }

        } catch (ConnectionException) {
            return $this->fallo($usuario, 'sin respuesta');
        }

        // Si el envío salió y la respuesta se perdió, Authentik pudo haberla cambiado: no se afirma nada.
        try {
            $respuesta = $this->api()->post($url.'set_password/', ['password' => $nueva]);
        } catch (ConnectionException) {
            $this->anotar($usuario, 'sin respuesta al cambiar');

            return ResultadoCambio::SinConfirmar;
        }

        if ($respuesta->successful()) {
            return ResultadoCambio::Ok;
        }

        if ($respuesta->status() === 400) {
            $this->motivo = $this->motivoConocido($respuesta);
            $this->anotar($usuario, 'HTTP 400');

            return ResultadoCambio::Rechazada;
        }

        return $this->fallo($usuario, 'HTTP '.$respuesta->status());
    }

    protected function motivoConocido(Response $respuesta): ?string
    {
        $cuerpo = $respuesta->body();

        foreach (self::MOTIVOS as $patron => $frase) {
            if (preg_match($patron, $cuerpo)) {
                return $frase;
            }
        }

        return null;
    }

    protected function fallo(User $usuario, string $causa): ResultadoCambio
    {
        $this->anotar($usuario, $causa);

        return ResultadoCambio::Fallo;
    }

    protected function anotar(User $usuario, string $causa): void
    {
        Log::warning('Authentik: no se pudo cambiar la contraseña', ['usuario_id' => $usuario->id, 'causa' => $causa]);
    }

    protected function api(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.authentik.base_url'), '/'))
            ->withToken(config('services.authentik.password_token'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(10);
    }
}
