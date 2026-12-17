<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccionAuditoria;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Ingreso por Authentik (OIDC). Authentik autentica, pero no da de alta: las
 * cuentas las crea un administrador en Documenta, que es de donde salen hacia
 * allá. Una identidad que Authentik conoce y esta base de datos no, no entra.
 */
class AuthentikController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('authentik')->redirect();
    }

    public function callback(Request $request, Auditor $auditor): RedirectResponse
    {
        // La ruta ya no está en `guest` (PWD-04): con sesión abierta solo sirve
        // para volver de la reautenticación; sin esa marca, lo que hacía `guest`.
        if (Auth::check()) {
            return $request->session()->pull('authentik_reautenticar')
                ? $this->volverDeReautenticar($request)
                : redirect()->route('inicio');
        }

        try {
            $remoto = Socialite::driver('authentik')->user();
        } catch (\Throwable $e) {
            report($e);

            return $this->rechazar('No se pudo completar el ingreso con Authentik. Inténtalo de nuevo.');
        }

        $local = $this->cuentaLocalDe($remoto);
        $sub = (string) $remoto->getId();

        if ($local === null) {
            // Queda el rastro: sin esto, un rechazo es indistinguible de una
            // falla de configuración cuando alguien llama a soporte.
            Log::warning('Authentik: identidad sin cuenta local', [
                'username' => $remoto->preferred_username,
                'sub' => $sub,
            ]);

            return $this->rechazar('Tu usuario no está registrado en Documenta. Contacta a un administrador.');
        }

        // La cuenta ya está ligada a otro `sub`: es otra cuenta de Authentik
        // con el mismo documento. No se reemplaza; lo resuelve un administrador.
        if (filled($local->authentik_sub) && $local->authentik_sub !== $sub) {
            Log::warning('Authentik: otro sub con el mismo documento', [
                'user_id' => $local->id,
                'username' => $remoto->preferred_username,
                'sub' => $sub,
            ]);

            return $this->rechazar('Tu usuario no está registrado en Documenta. Contacta a un administrador.');
        }

        // Mismo corte que el ingreso por contraseña: una cuenta desactivada
        // sigue desactivada aunque Authentik la dé por buena.
        if (! $local->activo) {
            return $this->rechazar('Tu cuenta está desactivada. Comunícate con el administrador.');
        }

        Auth::login($local);
        $request->session()->regenerate();
        $request->session()->forget('ingreso_emergencia'); // DOC-35: la sesión de emergencia no se hereda
        $this->guardarAuthTime($request, $remoto);
        // El primer ingreso deja ligado el `sub`; los siguientes entran por él.
        $local->forceFill(['ultimo_acceso_at' => now(), 'authentik_sub' => $local->authentik_sub ?: ($sub ?: null)])->save();

        $auditor->registrar(AccionAuditoria::Ingreso, $local, 'Ingreso por Authentik');

        return redirect()->intended(route('inicio'));
    }

    /**
     * Regreso de `ContrasenaController::verificar`: tiene que ser la misma
     * persona de la sesión. Nunca cambia de sesión ni redirige a donde diga el
     * navegador: solo a rutas fijas.
     */
    protected function volverDeReautenticar(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        $clave = "contrasena:{$usuario->id}";

        try {
            $remoto = Socialite::driver('authentik')->user();
        } catch (\Throwable $e) {
            // Solo la clase: en el camino de la contraseña no se reporta la excepción completa (plan D2).
            Log::warning('Authentik: falló el regreso de la reautenticación', ['usuario_id' => $usuario->id, 'causa' => $e::class]);

            return redirect()->route('perfil.edit')->with('error', 'No se pudo confirmar tu identidad con Authentik. Inténtalo de nuevo.');
        }

        // Misma regla que el ingreso (DOC-22 CA-06): otro `sub` con la misma cédula no es la misma cuenta.
        $sub = (string) $remoto->getId();
        $otroSub = filled($usuario->authentik_sub) && $usuario->authentik_sub !== $sub;

        if ($otroSub || $this->cuentaLocalDe($remoto)?->is($usuario) !== true) {
            RateLimiter::hit($clave, 900);
            Log::warning('Authentik: reautenticación de otra persona', ['usuario_id' => $usuario->id]);

            return redirect()->route('perfil.edit')->with('error', 'No pudimos confirmar tu cuenta del Comité. Comunícate con tu coordinación.');
        }

        // Solo vale si Authentik confirma que acaba de escribir la contraseña (auth_time reciente).
        // Sin esa prueba no se asume nada, y se corta aquí para no entrar en un bucle con `verificar` (R4).
        if (! $this->guardarAuthTime($request, $remoto) || ! ContrasenaController::ingresoReciente($request)) {
            Log::warning('Authentik: la reautenticación no trajo un ingreso reciente', ['usuario_id' => $usuario->id]);

            return redirect()->route('perfil.edit')->with('error', 'Authentik no confirmó que escribieras tu contraseña. Cierra sesión, vuelve a entrar e inténtalo otra vez.');
        }

        return redirect()->route('perfil.contrasena');
    }

    /** Guarda el `auth_time` del `id_token` (sin verificar firma: llegó directo del endpoint de token por TLS). */
    protected function guardarAuthTime(Request $request, object $remoto): bool
    {
        $partes = explode('.', (string) ($remoto->accessTokenResponseBody['id_token'] ?? ''));
        $reclamos = json_decode(base64_decode(strtr($partes[1] ?? '', '-_', '+/')), true);
        $authTime = is_array($reclamos) ? ($reclamos['auth_time'] ?? null) : null;

        if (! is_numeric($authTime)) {
            $request->session()->forget('authentik_auth_at');

            return false;
        }

        $request->session()->put('authentik_auth_at', (int) $authTime);

        return true;
    }

    /**
     * A quién de esta base corresponde la identidad que devolvió Authentik
     * (DOC-22, CA-06 y CA-07).
     *
     * Primero por el `sub` del OIDC, que queda guardado desde el primer
     * ingreso. Si no está, por el documento (`preferred_username`),
     * normalizado igual que al guardarlo. Un documento que queda vacío no
     * busca nada: nunca puede caer en un usuario sin documento. El correo ya
     * no sirve para entrar.
     */
    protected function cuentaLocalDe(object $remoto): ?User
    {
        $sub = (string) $remoto->getId();

        if ($sub !== '' && $local = User::where('authentik_sub', $sub)->first()) {
            return $local;
        }

        // DOC-22: el usuario se compara TAL CUAL (solo sin espacios a los
        // lados): «adminDocumenta» no liga con «ADMINDOCUMENTA». La base puede
        // comparar sin distinguir mayúsculas (MySQL), así que se confirma en PHP.
        $usuario = trim((string) $remoto->preferred_username);

        // Una cédula escrita con puntos o espacios («1.017.000.111») es la
        // misma cédula: solo para usuarios hechos de dígitos.
        if (preg_match('/^[0-9][0-9.\s-]*$/', $usuario)) {
            $usuario = preg_replace('/\D/', '', $usuario);
        }

        return $usuario !== ''
            ? User::where('documento', $usuario)->get()->first(fn (User $u) => $u->documento === $usuario)
            : null;
    }

    /** El mensaje sale por el mismo bloque de errores que ya pinta la vista de ingreso. */
    protected function rechazar(string $mensaje): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['identificador' => $mensaje]);
    }
}
