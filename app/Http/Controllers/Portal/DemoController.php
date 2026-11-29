<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\UsuariosDemo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Entrada directa al portal como paciente de demostracion, para que
 * cualquiera pruebe el portal sin el email del acceso real (los pacientes
 * demo tienen direcciones @example.com, que no existen).
 *
 * Aparte de AccesoController a proposito: ese flujo tiene una regla que no se
 * toca (la respuesta nunca depende del DNI), y esta entrada solo responde
 * distinto para los DNI de la lista demo, que son publicos.
 *
 * POST y no GET: un link que inicia sesion lo puede seguir cualquier pagina
 * o un previsualizador de enlaces.
 */
class DemoController extends Controller
{
    public function entrar(Request $request, string $documento): RedirectResponse
    {
        $persona = UsuariosDemo::pacienteDemo($documento);

        abort_unless($persona !== null, 404);

        Auth::guard('paciente')->login($persona);
        $request->session()->regenerate();

        return redirect()->route('portal.inicio');
    }
}
