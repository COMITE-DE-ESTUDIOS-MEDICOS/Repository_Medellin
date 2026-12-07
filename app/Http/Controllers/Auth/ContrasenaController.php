<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccionAuditoria;
use App\Enums\ResultadoCambio;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ContrasenaCambiada;
use App\Services\Auditor;
use App\Services\AuthentikContrasena;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/** Cambio de contraseña de la propia persona (DOC-35). */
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

    public function edit(Request $request, AuthentikContrasena $servicio): View|RedirectResponse
    {
        if ($motivo = $servicio->motivoNoDisponible($request->user())) {
            return redirect()->route('perfil.edit')->with('error', $motivo);
        }

        if (! self::ingresoReciente($request)) {
            return redirect()->route('perfil.contrasena.verificar');
        }

        return view('perfil.contrasena');
    }

    /** Orden del plan (D3): disponible, límite, ingreso reciente, reglas, Authentik. Solo `$request->user()`. */
    public function update(Request $request, AuthentikContrasena $servicio, Auditor $auditor): RedirectResponse
    {
        $usuario = $request->user();
        $clave = "contrasena:{$usuario->id}";

        if ($motivo = $servicio->motivoNoDisponible($usuario)) {
            return back()->withErrors(['password' => $motivo]);
        }

        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return back()->withErrors(['password' => 'Demasiados intentos. Espera unos minutos y vuelve a intentarlo.']);
        }

        if (! self::ingresoReciente($request)) {
            return redirect()->route('perfil.contrasena.verificar');
        }

        $datos = Validator::make($request->only('password', 'password_confirmation'), [
            'password' => ['required', 'string', 'min:10', 'max:255', 'confirmed', function ($campo, $valor, $falla) use ($usuario) {
                // Se compara sin puntos, espacios ni guiones: «1.017.000.111» también es la cédula.
                $cedula = User::normalizarDocumento($usuario->documento);
                if ($cedula !== '' && is_string($valor) && str_contains(User::normalizarDocumento($valor), $cedula)) {
                    $falla('No puedes usar tu número de cédula como contraseña.');
                }
            }],
        ], [
            'password.required' => 'Escribe tu contraseña nueva.',
            'password.min' => 'La contraseña debe tener al menos 10 caracteres.',
            'password.max' => 'La contraseña no puede pasar de 255 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden. Escríbelas de nuevo.',
        ]);

        if ($datos->fails()) {
            RateLimiter::hit($clave, 900);

            return back()->withErrors($datos);
        }

        $resultado = $servicio->cambiar($usuario, $datos->validated()['password']);

        if ($resultado === ResultadoCambio::SinConfirmar) {
            // No se sabe si cambió: queda el rastro, pero la marca sigue y no hay aviso de «se cambió».
            $auditor->registrar(AccionAuditoria::ContrasenaCambioSinConfirmar, $usuario, 'Intentó cambiar su contraseña; Authentik no confirmó');
        }

        if ($resultado !== ResultadoCambio::Ok) {
            if ($resultado->cuentaComoFallo()) {
                RateLimiter::hit($clave, 900);
            }

            return back()->withErrors(['password' => $servicio->mensaje($resultado)]);
        }

        $teniaMarca = (bool) $usuario->debe_cambiar_password;
        $usuario->forceFill(['debe_cambiar_password' => false])->save();
        $auditor->registrar(AccionAuditoria::ContrasenaCambiada, $usuario, 'Cambió su contraseña');
        $usuario->notify(new ContrasenaCambiada(now()));
        RateLimiter::clear($clave);

        return redirect()->route($teniaMarca ? 'inicio' : 'perfil.edit')->with('exito', $resultado->mensaje());
    }

    /** Authentik pide la contraseña otra vez; vuelve por la misma URL del ingreso. */
    public function verificar(Request $request): SymfonyRedirectResponse
    {
        $request->session()->put('authentik_reautenticar', true);

        return Socialite::driver('authentik')->with(['prompt' => 'login', 'max_age' => 0])->redirect();
    }
}
