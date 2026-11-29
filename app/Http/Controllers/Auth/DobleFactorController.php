<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\DobleFactor;
use App\Support\UsuariosDemo;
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
        $usuario = $this->usuarioPendiente($request);

        if (! $usuario) {
            return $this->volverAlLogin($request, 'Ingresá de nuevo con tu usuario y contraseña.');
        }

        // A quien entra con una cuenta demo sin haber escaneado el QR del
        // login, se lo vuelve a ofrecer aca, donde lo necesita.
        $esDemo = DobleFactor::esCuentaDemo($usuario);

        return view('auth.doble-factor', [
            'qrDemo' => $esDemo ? UsuariosDemo::qr() : null,
            'secretoDemo' => $esDemo ? UsuariosDemo::secretoLegible() : null,
        ]);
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

        // Un codigo con letras es de recuperacion: los de la app son 6 digitos.
        $deRecuperacion = ! DobleFactor::esCodigoDeApp($datos['codigo']);

        $valido = $deRecuperacion
            ? DobleFactor::usarCodigoRecuperacion($usuario, $datos['codigo'])
            : DobleFactor::verificar($usuario, $datos['codigo']);

        if (! $valido) {
            DobleFactor::registrarFallo($usuario);

            throw ValidationException::withMessages([
                'codigo' => 'El código no es correcto o ya se usó. Tipeá el que muestra la app ahora.',
            ]);
        }

        DobleFactor::limpiarFallos($usuario);
        $request->session()->forget(self::SESION);

        Auth::guard('web')->login($usuario);
        $request->session()->regenerate();

        $respuesta = redirect()->intended(route('inicio'));

        if ($deRecuperacion) {
            // Si entro con uno de estos, probablemente perdio el celular: que
            // sepa cuantos le quedan y donde volver a configurar la app.
            $respuesta->with('aviso', sprintf(
                'Entraste con un código de recuperación. Te quedan %d. Si cambiaste de celular, volvé a configurar la app desde «Seguridad».',
                DobleFactor::codigosRestantes($usuario),
            ));
        }

        return $respuesta;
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
