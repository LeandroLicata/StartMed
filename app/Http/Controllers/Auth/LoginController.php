<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\UsuariosDemo;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Contrasenas incorrectas seguidas por usuario + IP antes de esperar un minuto. */
    public const INTENTOS_FALLIDOS = 5;

    public function mostrarFormulario(): View
    {
        $demo = UsuariosDemo::paraLogin();

        return view('auth.login', [
            'usuariosDemo' => $demo,
            'qrDemo' => $demo->isNotEmpty() ? UsuariosDemo::qr() : null,
            'secretoDemo' => $demo->isNotEmpty() ? UsuariosDemo::secretoLegible() : null,
            // La entrada directa del portal solo existe en `local`.
            'pacienteDemo' => Route::has('portal.entrar-local') && $demo->isNotEmpty(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credenciales = $request->validate([
            'nombreUsuario' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        // No depender de la collation de MySQL para el case-insensitive: se
        // normaliza el usuario en el login y al crearlo (ver DemoSeeder).
        $credenciales['nombreUsuario'] = mb_strtolower(trim($credenciales['nombreUsuario']));

        // `validate` y no `attempt`: comprueba la contrasena sin iniciar
        // sesion, porque con segundo factor la sesion se abre recien despues
        // del codigo. El EloquentUserProvider ignora la clave `password` al
        // buscar el registro y la compara contra Usuario::getAuthPassword().
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        // Solo cuentan los intentos fallidos, por usuario + IP: mucha gente
        // detras de la misma IP entrando bien (con la misma cuenta demo,
        // incluso) no se bloquea entre si, y adivinar la contrasena de una
        // cuenta sigue frenado. El tope por IP de la ruta es aparte.
        $claveIntentos = 'login:'.$credenciales['nombreUsuario'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($claveIntentos, self::INTENTOS_FALLIDOS)) {
            throw ValidationException::withMessages([
                'nombreUsuario' => sprintf(
                    'Demasiados intentos fallidos. Probá de nuevo en %d segundos.',
                    RateLimiter::availableIn($claveIntentos),
                ),
            ]);
        }

        if (! $guard->validate($credenciales)) {
            RateLimiter::hit($claveIntentos, 60);

            throw ValidationException::withMessages([
                'nombreUsuario' => 'Las credenciales no coinciden con nuestros registros.',
            ]);
        }

        RateLimiter::clear($claveIntentos);

        /** @var Usuario $usuario */
        $usuario = $guard->getLastAttempted();

        if ($usuario->estaDadoDeBaja()) {
            throw ValidationException::withMessages([
                'nombreUsuario' => 'Este usuario esta dado de baja.',
            ]);
        }

        if ($usuario->tieneDobleFactor()) {
            // Id nuevo de sesion ya en este paso: el estado "contrasena correcta"
            // vale algo y no tiene que quedar atado a un id que se conocia antes.
            $request->session()->regenerate();
            $request->session()->put(DobleFactorController::SESION, [
                'idUsuario' => $usuario->idUsuario,
                'expira' => now()->addMinutes(config('doble_factor.minutos_pendiente'))->getTimestamp(),
            ]);

            return redirect()->route('login.doble-factor');
        }

        $guard->login($usuario);
        $request->session()->regenerate();

        // La ruta inicial depende del rol, la resuelve el punto de entrada.
        return redirect()->intended(route('inicio'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
