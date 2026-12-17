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
 * MySQL y SQLite solo no hallan la fila; PostgreSQL rechaza la consulta (y deja abortada la transacción).
 * Corre justo antes de resolver los modelos de la ruta, ya con la sesión y la dependencia puestas.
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
                $llave === $modelo->getKeyName() => preg_match('/^[0-9]{1,18}$/', $valor) === 1,
                default => true,
            };

            abort_unless($valido, 404);
        }

        return $next($request);
    }
}
