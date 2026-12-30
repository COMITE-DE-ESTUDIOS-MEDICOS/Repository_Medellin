<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Un correo no lleva ningún espacio en blanco dentro (espacio, tabulador,
 * espacio duro…): la regla «email» deja pasar varios. Va después de «email»
 * y con «bail» delante, para que aquí no llegue un valor que no sea texto.
 *
 * Los extremos no se miran: los formularios ya los recortan antes, y en la
 * carga por Excel un espacio duro ahí no se ve y siempre ha entrado.
 */
class CorreoSinEspacios implements ValidationRule
{
    public function validate(string $atributo, mixed $valor, Closure $falla): void
    {
        if (preg_match('/\s/u', Str::trim((string) $valor)) !== 0) {
            $falla('validation.email')->translate();
        }
    }
}
