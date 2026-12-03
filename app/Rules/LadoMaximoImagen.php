<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Rechaza las imágenes con un lado por encima del tope del servidor. Solo mira
 * imágenes: un PDF no tiene «lado» y pasa de largo.
 *
 * getimagesize lee la cabecera y no decodifica la imagen, así que sirve
 * también contra una que declare 60 000 px por lado para agotar la
 * memoria del servidor al abrirla.
 */
class LadoMaximoImagen implements ValidationRule
{
    public function validate(string $atributo, mixed $valor, Closure $falla): void
    {
        if (! $valor instanceof UploadedFile || ! str_starts_with((string) $valor->getMimeType(), 'image/')) {
            return;
        }

        [$ancho, $alto] = @getimagesize($valor->getRealPath()) ?: [0, 0];
        $tope = config('repositorio.imagen.lado_maximo_servidor');

        if (max($ancho, $alto) > $tope) {
            // En una lista (archivo.0) dice cuál; en un campo solo, «La imagen».
            $cual = ctype_digit(Str::afterLast($atributo, '.')) && str_contains($atributo, '.')
                ? 'La imagen del archivo '.((int) Str::afterLast($atributo, '.') + 1) : 'La imagen';

            $falla("{$cual} mide {$ancho} × {$alto} px y el máximo es {$tope} px por lado. "
                .'Reduce su tamaño o envíala con menos resolución.');
        }
    }
}
