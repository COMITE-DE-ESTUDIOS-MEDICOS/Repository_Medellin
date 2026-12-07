<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccionAuditoria;
use App\Enums\TemaInterfaz;
use App\Http\Controllers\Controller;
use App\Services\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PerfilController extends Controller
{
    public function edit(): View
    {
        return view('perfil.edit');
    }

    public function update(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cargo' => ['nullable', 'string', 'max:150'],
        ], attributes: ['name' => 'nombre']);

        $request->user()->update($datos);

        return back()->with('exito', 'Datos actualizados.');
    }

    /**
     * DOC-22: la contraseña de las personas la gestiona Authentik. Aquí solo
     * la cambia el superadministrador, la de su entrada de emergencia.
     */
    public function actualizarPassword(Request $request, Auditor $auditor): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->es_superadmin, 403, 'No tienes permiso.');

        $clave = "contrasena-emergencia:{$usuario->id}";
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return back()->withErrors(['password' => 'Demasiados intentos. Espera unos minutos y vuelve a intentarlo.']);
        }

        $validador = Validator::make($request->only('current_password', 'password', 'password_confirmation'), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed', function ($campo, $valor, $falla) use ($usuario) {
                if (is_string($valor) && Hash::check($valor, $usuario->password)) {
                    $falla('La contraseña nueva no puede ser igual a la actual.');
                }
            }],
        ], [
            'current_password.required' => 'Escribe tu contraseña actual.',
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'password.required' => 'Escribe tu contraseña nueva.',
            'password.min' => 'La contraseña nueva debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña no puede pasar de 255 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden. Escríbelas de nuevo.',
        ]);

        if ($validador->fails()) {
            RateLimiter::hit($clave, 900);

            return back()->withErrors($validador);
        }

        $usuario->forceFill([
            'password' => Hash::make($validador->validated()['password']),
            'remember_token' => Str::random(60),
        ])->save();

        // Cierra las demás sesiones de la cuenta (solo sirve con SESSION_DRIVER=database; R6).
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $usuario->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $auditor->registrar(AccionAuditoria::ContrasenaEmergenciaCambiada, $usuario, 'Cambió su contraseña de emergencia');
        RateLimiter::clear($clave);

        return back()->with('exito', 'Tu contraseña de emergencia quedó cambiada.');
    }

    /**
     * La preferencia vive en la cuenta, no en el navegador: acompaña a la
     * persona en cualquier equipo donde inicie sesión.
     */
    public function actualizarTema(Request $request): RedirectResponse|Response
    {
        $datos = $request->validate([
            'tema' => ['required', Rule::enum(TemaInterfaz::class)],
        ], attributes: ['tema' => 'tema de la interfaz']);

        $request->user()->update($datos);

        // El interruptor de la barra superior ya cambió el tema en pantalla y
        // solo necesita que quede guardado: devolverle una redirección lo
        // obligaría a descargar otra página entera para nada.
        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return back()->with('exito', 'Tema actualizado.');
    }
}
