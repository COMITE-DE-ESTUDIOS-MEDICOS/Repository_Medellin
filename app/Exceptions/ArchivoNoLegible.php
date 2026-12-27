<?php

namespace App\Exceptions;

use Illuminate\Http\Response;
use RuntimeException;
use Throwable;

/**
 * El disco no contestó o no dejó leer un archivo (DOC-39, CA-44). Se registra como cualquier
 * excepción y la persona ve un aviso. No redirige: la vista previa va dentro de un marco.
 */
class ArchivoNoLegible extends RuntimeException
{
    public function __construct(string $mensaje, ?Throwable $causa = null)
    {
        parent::__construct($mensaje, 0, $causa);
    }

    public function render(): Response
    {
        return response()->view('errors.archivo-no-disponible', ['volver' => $this->volver()], 503);
    }

    /**
     * A dónde lleva «Volver»: a la página de la que vino la persona, si es de este sitio; si no,
     * al inicio con sesión, y a ninguna parte sin ella. No sirve url()->previous(): sin Referer
     * toma la última dirección de la sesión, que puede ser una descarga o la misma que falló.
     */
    private function volver(): ?string
    {
        $sitio = request()->getSchemeAndHttpHost();
        $origen = (string) request()->headers->get('referer');

        if (str_starts_with($origen, $sitio.'/') && $origen !== $sitio.request()->getRequestUri()) {
            return $origen;
        }

        return auth()->check() ? route('inicio') : null;
    }
}
