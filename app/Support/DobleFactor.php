<?php

namespace App\Support;

use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/**
 * Segundo factor del staff: codigos TOTP de una app autenticadora (Google
 * Authenticator, Microsoft Authenticator, 2FAS...).
 *
 * El servidor y la app comparten un secreto; los dos calculan el codigo a
 * partir de ese secreto y la hora, asi que verificar no hace I/O de red.
 * Por eso es una clase estatica y no una interfaz del contenedor como
 * GestorDocumental.
 *
 * Las cuentas demo (las que tienen `doble_factor.secreto_demo`) comparten un
 * secreto publico: ver config/doble_factor.php para por que se saltean el
 * bloqueo por intentos y el anti-reuso.
 */
final class DobleFactor
{
    public static function generarSecreto(): string
    {
        return self::motor()->generateSecretKey(32);
    }

    /**
     * Si el codigo es valido para el usuario. Un codigo valido se gasta: el
     * mismo no vuelve a servir aunque siga dentro de su ventana de tiempo.
     */
    public static function verificar(Usuario $usuario, string $codigo): bool
    {
        // La app lo muestra como «482 913»; la gente lo tipea con o sin espacio.
        $codigo = preg_replace('/\D/', '', $codigo);

        if (strlen($codigo) !== 6 || ! $usuario->tieneDobleFactor()) {
            return false;
        }

        // Con $oldTimestamp no nulo, la libreria devuelve el paso (ventana de
        // 30 s) en el que coincidio, en vez de true.
        $paso = self::motor()->verifyKeyNewer(
            $usuario->secretoDobleFactorUsuario,
            $codigo,
            0,
            config('doble_factor.ventana'),
        );

        if ($paso === false) {
            return false;
        }

        if (self::esCuentaDemo($usuario)) {
            return true;
        }

        // Anti-reuso: alguien que vio el codigo por encima del hombro no puede
        // usarlo despues. `add` es atomico, asi que dos pedidos simultaneos
        // con el mismo codigo no pasan los dos. La entrada dura mas que la
        // ventana en la que ese codigo seria aceptado.
        $ttl = (2 * config('doble_factor.ventana') + 2) * 30;

        return Cache::add("doble-factor:usado:{$usuario->idUsuario}:{$paso}", true, $ttl);
    }

    public static function esCuentaDemo(Usuario $usuario): bool
    {
        $demo = config('doble_factor.secreto_demo');

        return filled($demo)
            && $usuario->secretoDobleFactorUsuario !== null
            && hash_equals($demo, $usuario->secretoDobleFactorUsuario);
    }

    /**
     * Bloqueo por codigos incorrectos, por usuario (el `throttle` de la ruta
     * es por IP). Las cuentas demo no se bloquean: ver la config.
     */
    public static function estaBloqueado(Usuario $usuario): bool
    {
        return ! self::esCuentaDemo($usuario)
            && RateLimiter::tooManyAttempts(self::claveIntentos($usuario), config('doble_factor.intentos'));
    }

    public static function registrarFallo(Usuario $usuario): void
    {
        if (! self::esCuentaDemo($usuario)) {
            RateLimiter::hit(self::claveIntentos($usuario), config('doble_factor.minutos_bloqueo') * 60);
        }
    }

    public static function limpiarFallos(Usuario $usuario): void
    {
        RateLimiter::clear(self::claveIntentos($usuario));
    }

    private static function claveIntentos(Usuario $usuario): string
    {
        return "doble-factor:intentos:{$usuario->idUsuario}";
    }

    private static function motor(): Google2FA
    {
        return new Google2FA;
    }
}
