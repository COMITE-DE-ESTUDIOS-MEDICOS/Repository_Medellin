<?php

namespace App\Http\Middleware;

use App\Services\AuthentikContrasena;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * DOC-35 (plan D5): quien tiene la contraseña temporal solo abre la pantalla de cambiarla.
 * Si todavía no puede cambiarla (sin llave o sin cuenta ligada) no se le cierra el paso:
 * entra con el aviso (`$contrasenaTemporal`). El superadministrador de emergencia no la tiene.
 */
class ExigirContrasenaPropia
{
    private const LIBRES = ['perfil.contrasena', 'perfil.contrasena.update', 'perfil.contrasena.verificar', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario?->debe_cambiar_password || $request->session()->get('ingreso_emergencia')) {
            return $next($request);
        }

        if (app(AuthentikContrasena::class)->motivoNoDisponible($usuario) !== null) {
            View::share('contrasenaTemporal', true);

            return $next($request);
        }

        if ($request->routeIs(...self::LIBRES)) {
            return $next($request);
        }

        // Una petición de Livewire o JSON no se redirige: la respuesta no lleva datos.
        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(403, 'Antes de seguir, ponte una contraseña propia.');
        }

        return redirect()->route('perfil.contrasena');
    }
}
