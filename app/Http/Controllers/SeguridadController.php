<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Support\Auditor;
use App\Support\DobleFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * «Seguridad»: cada usuario del staff activa, desactiva o renueva su segundo
 * factor. Es de la propia cuenta, sin rol: cualquiera con sesion entra.
 *
 * Activar tiene dos pasos a proposito: primero se guarda el secreto sin
 * confirmar y se muestra el QR; recien cuando el usuario tipea el primer
 * codigo queda activo. Asi un QR mal escaneado no deja a nadie afuera.
 *
 * Las acciones que cambian el segundo factor piden la contrasena: con una
 * sesion abierta y desatendida, otra persona podria cargar su propio celular
 * o desactivarlo.
 */
class SeguridadController extends Controller
{
    /** Clave del flash con los codigos de recuperacion en claro (se ven una vez). */
    public const CODIGOS = 'codigosRecuperacion';

    public function mostrar(Request $request): View
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $pendiente = $usuario->secretoDobleFactorUsuario !== null && ! $usuario->tieneDobleFactor();

        return view('cuenta.seguridad', [
            'usuario' => $usuario,
            'esDemo' => DobleFactor::esCuentaDemo($usuario),
            'pendiente' => $pendiente,
            'qr' => $pendiente
                ? DobleFactor::qrSvg(DobleFactor::urlOtpauth($usuario->nombreUsuario, $usuario->secretoDobleFactorUsuario))
                : null,
            'secretoLegible' => $pendiente ? DobleFactor::secretoLegible($usuario->secretoDobleFactorUsuario) : null,
            'restantes' => DobleFactor::codigosRestantes($usuario),
            'codigosNuevos' => $request->session()->get(self::CODIGOS),
        ]);
    }

    /**
     * Primer paso: un secreto nuevo, todavia sin confirmar.
     */
    public function iniciar(Request $request): RedirectResponse
    {
        $usuario = $this->usuarioQuePuedeCambiar($request);
        $request->validate(['password' => ['required', 'current_password:web']]);

        if ($usuario->tieneDobleFactor()) {
            return back()->with('aviso', 'La verificación en dos pasos ya está activa.');
        }

        $usuario->forceFill([
            'secretoDobleFactorUsuario' => DobleFactor::generarSecreto(),
            'fechaConfirmacionDobleFactorUsuario' => null,
            'codigosRecuperacionDobleFactorUsuario' => null,
        ])->save();

        return redirect()->route('seguridad');
    }

    /**
     * Segundo paso: el primer codigo de la app confirma el QR.
     */
    public function confirmar(Request $request): RedirectResponse
    {
        $usuario = $this->usuarioQuePuedeCambiar($request);
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:20']]);

        if (! DobleFactor::verificarParaActivar($usuario, $datos['codigo'])) {
            throw ValidationException::withMessages([
                'codigo' => 'El código no coincide. Revisá que escaneaste este QR y tipeá el código que muestra la app ahora.',
            ]);
        }

        $codigos = DobleFactor::generarCodigosRecuperacion();

        $usuario->forceFill([
            'fechaConfirmacionDobleFactorUsuario' => now(),
            'codigosRecuperacionDobleFactorUsuario' => DobleFactor::hashesDe($codigos),
        ])->save();

        Auditor::registrar(Auditor::DOBLE_FACTOR, $usuario, $this->comoSeLlama($usuario).': activó la verificación en dos pasos');

        return redirect()->route('seguridad')
            ->with('exito', 'Listo: desde ahora el inicio de sesión te va a pedir el código de la app.')
            ->with(self::CODIGOS, $codigos);
    }

    /**
     * Codigos de recuperacion nuevos; los anteriores dejan de valer.
     */
    public function regenerarCodigos(Request $request): RedirectResponse
    {
        $usuario = $this->usuarioQuePuedeCambiar($request);
        $request->validate(['password' => ['required', 'current_password:web']]);

        if (! $usuario->tieneDobleFactor()) {
            return back();
        }

        $codigos = DobleFactor::generarCodigosRecuperacion();
        $usuario->forceFill(['codigosRecuperacionDobleFactorUsuario' => DobleFactor::hashesDe($codigos)])->save();

        Auditor::registrar(Auditor::DOBLE_FACTOR, $usuario, $this->comoSeLlama($usuario).': generó códigos de recuperación nuevos');

        return redirect()->route('seguridad')
            ->with('exito', 'Generaste códigos nuevos. Los anteriores ya no sirven.')
            ->with(self::CODIGOS, $codigos);
    }

    /**
     * Desactiva el segundo factor, o cancela una activacion a medio hacer.
     * Cancelar no pide contrasena: un secreto sin confirmar no protege nada.
     */
    public function desactivar(Request $request): RedirectResponse
    {
        $usuario = $this->usuarioQuePuedeCambiar($request);
        $estabaActivo = $usuario->tieneDobleFactor();

        if ($estabaActivo) {
            $request->validate(['password' => ['required', 'current_password:web']]);
        }

        $usuario->forceFill([
            'secretoDobleFactorUsuario' => null,
            'fechaConfirmacionDobleFactorUsuario' => null,
            'codigosRecuperacionDobleFactorUsuario' => null,
        ])->save();

        if (! $estabaActivo) {
            return redirect()->route('seguridad');
        }

        Auditor::registrar(Auditor::DOBLE_FACTOR, $usuario, $this->comoSeLlama($usuario).': desactivó la verificación en dos pasos');

        return redirect()->route('seguridad')->with('aviso', 'Desactivaste la verificación en dos pasos. Ya podés borrar StartMed de la app.');
    }

    /**
     * Las cuentas demo comparten un secreto publico: si alguien del publico
     * lo cambiara por el de su celular, dejaria afuera a todos los demas.
     */
    private function usuarioQuePuedeCambiar(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        if (DobleFactor::esCuentaDemo($usuario)) {
            throw ValidationException::withMessages([
                'demo' => 'Es una cuenta de demostración: su verificación en dos pasos es compartida y no se puede cambiar.',
            ]);
        }

        return $usuario;
    }

    private function comoSeLlama(Usuario $usuario): string
    {
        return 'Usuario «'.$usuario->nombreUsuario.'»';
    }
}
