<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\DobleFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Segundo paso del login del staff: el codigo de la app autenticadora.
 *
 * LoginController ya comprobo la contrasena y dejo en sesion quien la puso
 * bien (`SESION`), sin iniciar sesion. Aca se pide el codigo y recien con el
 * codigo correcto se abre la sesion del guard `web`.
 */
class DobleFactorController extends Controller
{
    public const SESION = 'login.doble_factor';

    public function mostrar(Request $request): View|RedirectResponse
    {
        if (! $this->usuarioPendiente($request)) {
            return $this->volverAlLogin($request, 'Ingresá de nuevo con tu usuario y contraseña.');
        }

        return view('auth.doble-factor');
    }

    public function verificar(Request $request): RedirectResponse
    {
        $usuario = $this->usuarioPendiente($request);

        if (! $usuario) {
            return $this->volverAlLogin($request, 'Pasó demasiado tiempo. Ingresá de nuevo con tu usuario y contraseña.');
        }

        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:20'],
        ]);

        if (DobleFactor::estaBloqueado($usuario)) {
            return $this->volverAlLogin($request, 'Demasiados códigos incorrectos. Esperá unos minutos e ingresá de nuevo.');
        }

        if (! DobleFactor::verificar($usuario, $datos['codigo'])) {
            DobleFactor::registrarFallo($usuario);

            throw ValidationException::withMessages([
                'codigo' => 'El código no es correcto o ya se usó. Tipeá el que muestra la app ahora.',
            ]);
        }

        DobleFactor::limpiarFallos($usuario);
        $request->session()->forget(self::SESION);

        Auth::guard('web')->login($usuario);
        $request->session()->regenerate();

        return redirect()->intended(route('inicio'));
    }

    /**
     * Quien puso bien la contrasena hace menos de `minutos_pendiente`, si
     * sigue pudiendo entrar. Se relee de la base: si mientras tanto lo dieron
     * de baja o le desactivaron el segundo factor, el paso pendiente no vale.
     */
    private function usuarioPendiente(Request $request): ?Usuario
    {
        $pendiente = $request->session()->get(self::SESION);

        if (! is_array($pendiente) || ($pendiente['expira'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $usuario = Usuario::find($pendiente['idUsuario'] ?? null);

        if (! $usuario || $usuario->estaDadoDeBaja() || ! $usuario->tieneDobleFactor()) {
            return null;
        }

        return $usuario;
    }

    private function volverAlLogin(Request $request, string $aviso): RedirectResponse
    {
        $request->session()->forget(self::SESION);

        return redirect()->route('login')->with('aviso', $aviso);
    }
}
