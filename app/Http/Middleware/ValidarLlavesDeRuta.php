<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una dirección con un número o un uuid mal escrito da «No encontrado» antes de buscar el modelo.
 * PostgreSQL rechaza la consulta con un error y MariaDB abre el registro 1 con «1abc».
 * Solo mira los parámetros que se resuelven a un modelo: los tokens de la vía pública no se tocan.
 */
class ValidarLlavesDeRuta
{
    public function handle(Request $request, Closure $next): Response
    {
        $ruta = $request->route();

        foreach ($ruta?->signatureParameters(['subClass' => UrlRoutable::class]) ?? [] as $parametro) {
            $valor = $ruta->parameter($parametro->getName());
            $clase = $parametro->getType()?->getName();

            if (! is_string($valor) || ! is_subclass_of($clase, Model::class) || $ruta->bindingFieldFor($parametro->getName())) {
                continue;
            }

            $modelo = new $clase;
            $llave = $modelo->getRouteKeyName();

            $valido = match (true) {
                $llave === 'uuid' || ($llave === $modelo->getKeyName() && $modelo->getKeyType() === 'string') => Str::isUuid($valor),
                $llave === $modelo->getKeyName() => $this->esNumero($valor),
                default => true,
            };

            abort_unless($valido, 404);
        }

        return $next($request);
    }

    /** Solo cifras y hasta el bigint más grande: uno mayor no vuelve igual de (int), que se queda en el tope. */
    private function esNumero(string $valor): bool
    {
        return ctype_digit($valor) && (ltrim($valor, '0') ?: '0') === (string) (int) $valor;
    }
}
