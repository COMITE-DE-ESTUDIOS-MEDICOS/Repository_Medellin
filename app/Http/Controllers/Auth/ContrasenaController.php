<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/** Cambio de contraseña de la propia persona (DOC-35). PWD-05 y PWD-09 completan `edit` y `update`. */
class ContrasenaController extends Controller
{
    /** Un ingreso a Authentik de hace más que esto obliga a escribir la contraseña de nuevo. */
    public const SEGUNDOS_INGRESO_RECIENTE = 600;

    /** Sin `auth_time` en la sesión no es reciente (R4). */
    public static function ingresoReciente(Request $request): bool
    {
        $en = $request->session()->get('authentik_auth_at');

        return is_int($en) && now()->timestamp - $en <= self::SEGUNDOS_INGRESO_RECIENTE;
    }

    public function edit(Request $request): RedirectResponse
    {
        if (! self::ingresoReciente($request)) {
            return redirect()->route('perfil.contrasena.verificar');
        }

        // ponytail: el formulario llega en PWD-05/PWD-09.
        return redirect()->route('perfil.edit')->with('exito', 'Identidad confirmada.');
    }

    /** Authentik pide la contraseña otra vez; vuelve por la misma URL del ingreso. */
    public function verificar(Request $request): SymfonyRedirectResponse
    {
        $request->session()->put('authentik_reautenticar', true);

        return Socialite::driver('authentik')->with(['prompt' => 'login', 'max_age' => 0])->redirect();
    }
}
