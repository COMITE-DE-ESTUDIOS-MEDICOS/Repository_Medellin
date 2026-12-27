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
        return response()->view('errors.archivo-no-disponible', [], 503);
    }
}
