<?php

namespace App\Support;

use App\Models\Usuario;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
     * Cuantos codigos de recuperacion se entregan al activar o regenerar.
     */
    public const CANTIDAD_RECUPERACION = 8;

    /**
     * Sin 0/o, 1/l/i: el codigo se copia a mano de un papel.
     */
    private const ALFABETO_RECUPERACION = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Si es un codigo de la app (6 digitos) y no uno de recuperacion.
     */
    public static function esCodigoDeApp(string $codigo): bool
    {
        return preg_match('/[a-z]/i', $codigo) !== 1
            && strlen(self::soloDigitos($codigo)) === 6;
    }

    /**
     * Si el codigo de la app es valido para un usuario con el segundo factor
     * activo. Un codigo valido se gasta: el mismo no vuelve a servir aunque
     * siga dentro de su ventana de tiempo.
     */
    public static function verificar(Usuario $usuario, string $codigo): bool
    {
        return $usuario->tieneDobleFactor() && self::verificarContraSecreto($usuario, $codigo);
    }

    /**
     * El primer codigo, que confirma que el QR quedo bien escaneado. Solo
     * vale para un secreto guardado y todavia sin confirmar.
     */
    public static function verificarParaActivar(Usuario $usuario, string $codigo): bool
    {
        return $usuario->tieneSecretoDobleFactor()
            && ! $usuario->tieneDobleFactor()
            && self::verificarContraSecreto($usuario, $codigo);
    }

    private static function verificarContraSecreto(Usuario $usuario, string $codigo): bool
    {
        // La app lo muestra como «482 913»; la gente lo tipea con o sin espacio.
        $codigo = self::soloDigitos($codigo);

        if (strlen($codigo) !== 6) {
            return false;
        }

        // Con $oldTimestamp no nulo, la libreria devuelve el paso (ventana de
        // 30 s) en el que coincidio, en vez de true.
        $secreto = self::secreto($usuario);

        if ($secreto === null) {
            return false;
        }

        $paso = self::motor()->verifyKeyNewer(
            $secreto,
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

    /**
     * Codigos nuevos, en claro, para mostrarselos al usuario UNA vez. En la
     * base se guarda solo su hash (`hashesDe`): quien lea la base, aun con
     * APP_KEY, no obtiene codigos usables.
     *
     * @return list<string> con el formato «abcde-fghjk»
     */
    public static function generarCodigosRecuperacion(): array
    {
        $alfabeto = self::ALFABETO_RECUPERACION;
        $maximo = strlen($alfabeto) - 1;

        return collect(range(1, self::CANTIDAD_RECUPERACION))
            ->map(function () use ($alfabeto, $maximo) {
                $codigo = '';
                for ($i = 0; $i < 10; $i++) {
                    $codigo .= $alfabeto[random_int(0, $maximo)];
                }

                return substr($codigo, 0, 5).'-'.substr($codigo, 5);
            })
            ->all();
    }

    /**
     * SHA-256 y no bcrypt: son 10 caracteres al azar (~50 bits), no una
     * contrasena elegida por una persona, asi que no hace falta un hash lento
     * para resistir un diccionario. Y el login compara contra los 8.
     *
     * @param  list<string>  $codigos
     * @return list<string>
     */
    public static function hashesDe(array $codigos): array
    {
        return array_map(fn (string $codigo) => self::hashRecuperacion($codigo), $codigos);
    }

    /**
     * Gasta un codigo de recuperacion. Bajo lockForUpdate para que dos
     * pedidos simultaneos con el mismo codigo no entren los dos.
     */
    public static function usarCodigoRecuperacion(Usuario $usuario, string $codigo): bool
    {
        if (! $usuario->tieneDobleFactor()) {
            return false;
        }

        $hash = self::hashRecuperacion($codigo);

        return DB::transaction(function () use ($usuario, $hash) {
            $fila = Usuario::whereKey($usuario->getKey())->lockForUpdate()->first();
            $restantes = $fila ? self::codigos($fila) : [];

            foreach ($restantes as $i => $guardado) {
                if (hash_equals($guardado, $hash)) {
                    unset($restantes[$i]);
                    $fila->forceFill(['codigosRecuperacionDobleFactorUsuario' => array_values($restantes)])->save();
                    $usuario->setRawAttributes($fila->getAttributes(), true);

                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Deja la cuenta sin segundo factor: secreto, confirmacion y codigos de
     * recuperacion. Tambien levanta un bloqueo por codigos incorrectos, que
     * ya no tiene sentido sin secreto.
     */
    public static function quitar(Usuario $usuario): void
    {
        $usuario->forceFill([
            'secretoDobleFactorUsuario' => null,
            'fechaConfirmacionDobleFactorUsuario' => null,
            'codigosRecuperacionDobleFactorUsuario' => null,
        ])->save();

        self::limpiarFallos($usuario);
    }

    public static function codigosRestantes(Usuario $usuario): int
    {
        return count(self::codigos($usuario));
    }

    /**
     * Hashes de los codigos de recuperacion; vacio si no se pueden descifrar
     * (mismo caso que `secreto()`).
     *
     * @return list<string>
     */
    private static function codigos(Usuario $usuario): array
    {
        try {
            return array_values($usuario->codigosRecuperacionDobleFactorUsuario ?? []);
        } catch (DecryptException) {
            return [];
        }
    }

    /**
     * La direccion otpauth:// que lee la app autenticadora desde el QR: lleva
     * el secreto, y el emisor y la cuenta con los que la app lo nombra.
     */
    public static function urlOtpauth(string $cuenta, string $secreto): string
    {
        return self::motor()->getQRCodeUrl(config('app.name'), $cuenta, $secreto);
    }

    /**
     * QR en SVG para insertar en la pagina, sin imagen externa: el secreto
     * nunca sale del servidor hacia un generador de QR de terceros.
     */
    public static function qrSvg(string $contenido, int $tamano = 192): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($tamano, 1), new SvgImageBackEnd)))
            ->writeString($contenido);

        // La declaracion XML sobra dentro de un documento HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /**
     * El secreto en grupos de 4, para tipearlo a mano si la camara no anda.
     */
    public static function secretoLegible(string $secreto): string
    {
        return trim(chunk_split($secreto, 4, ' '));
    }

    public static function esCuentaDemo(Usuario $usuario): bool
    {
        $demo = config('doble_factor.secreto_demo');

        $secreto = self::secreto($usuario);

        return filled($demo) && $secreto !== null && hash_equals($demo, $secreto);
    }

    /**
     * El secreto descifrado, o null si no hay o no se puede descifrar.
     *
     * No se puede descifrar si se escribio con otra APP_KEY: por ejemplo, la
     * demo sembrada desde una notebook contra la base del servidor sin usar la
     * APP_KEY del servidor (ver `demo:reiniciar`). Eso falla cerrado: el login
     * sigue pidiendo el codigo (Usuario::tieneDobleFactor no descifra) y ningun
     * codigo coincide, hasta que un administrador lo restablezca. Lo que no
     * hace es tirar una excepcion: la pantalla de login lee los secretos de las
     * cuentas demo, y un 500 ahi dejaria sin login a todos.
     */
    public static function secreto(Usuario $usuario): ?string
    {
        if (! $usuario->tieneSecretoDobleFactor()) {
            return null;
        }

        try {
            return $usuario->secretoDobleFactorUsuario;
        } catch (DecryptException) {
            // Sin el valor cifrado: solo quien es y que hacer.
            Log::error('Segundo factor: no se puede descifrar el secreto (¿se escribió con otra APP_KEY?). Hay que restablecerlo.', [
                'idUsuario' => $usuario->idUsuario,
            ]);

            return null;
        }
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

    private static function soloDigitos(string $codigo): string
    {
        return preg_replace('/\D/', '', $codigo);
    }

    private static function hashRecuperacion(string $codigo): string
    {
        // Sin guion ni espacios ni mayusculas: como lo haya copiado la persona.
        return hash('sha256', preg_replace('/[^a-z0-9]/', '', mb_strtolower($codigo)));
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
